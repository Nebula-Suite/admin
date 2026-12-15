<?php

/**
 * Magento → Nebula coverage audit.
 * Scans Magento core UI Components + Nebula JSON + Nebula layout XMLs,
 * cross-references them via multiple name-normalization heuristics, and
 * emits a Markdown matrix at docs/COVERAGE_MATRIX.md.
 *
 * Usage: php dev/tools/coverage_audit.php
 */

$root = dirname(__DIR__, 2);  // /home/jakub/qoliber-extensions/winqoo
$magentoRoot = "$root/vendor/mage-os";
$nebulaRoot  = "$root/app/code/Nebula";

// --- Discover Magento core UI Components ---
$magentoUi = [];
foreach (glob("$magentoRoot/module-*", GLOB_ONLYDIR) as $m) {
    $module = basename($m);
    foreach (glob("$m/view/adminhtml/ui_component/*.xml") as $xml) {
        $name = basename($xml, '.xml');
        $c = file_get_contents($xml);
        $kind = preg_match('/^\s*<listing\b/m', $c) ? 'grid' :
               (preg_match('/^\s*<form\b/m', $c) ? 'form' : 'other');
        $magentoUi[$name] = ['module' => $module, 'kind' => $kind];
    }
}

// --- Discover Nebula JSON + layout XMLs ---
$nebulaGrids  = array_map(fn ($p) => basename($p, '.json'), glob("$nebulaRoot/*/view/adminhtml/grid/*.json"));
$nebulaForms  = array_map(fn ($p) => basename($p, '.json'), glob("$nebulaRoot/*/view/adminhtml/form/*.json"));
$nebulaLayouts = array_map(fn ($p) => basename($p, '.xml'), glob("$nebulaRoot/*/view/adminhtml/layout/*.xml"));

// --- Normalize names for fuzzy matching ---
$norm = fn ($s) => str_replace(['_form','_listing','_grid','_edit','_new','_index','_view','_add'], '', strtolower($s));

$gridIdx = [];
foreach ($nebulaGrids as $g) {
    $gridIdx[$norm($g)][]  = $g;
}
$formIdx = [];
foreach ($nebulaForms as $f) {
    $formIdx[$norm($f)][]  = $f;
}
$layIdx  = [];
foreach ($nebulaLayouts as $l) {
    $layIdx[$norm($l)][]  = $l;
}

$match = function (string $magentoName, string $kind) use ($gridIdx, $formIdx, $layIdx, $nebulaGrids, $nebulaForms, $nebulaLayouts, $norm) {
    $n = $norm($magentoName);
    // 1. exact name hit in the target kind pool
    $pool = $kind === 'grid' ? $nebulaGrids : $nebulaForms;
    foreach ($pool as $candidate) {
        if ($magentoName === $candidate) {
            return $candidate;
        }
    }
    // 2. normalized hit in target pool
    $idx = $kind === 'grid' ? $gridIdx : $formIdx;
    if (isset($idx[$n])) {
        return $idx[$n][0];
    }
    // 3. layout XML with matching normalized name = a mapping exists
    foreach ($layIdx as $lnorm => $lnames) {
        if ($lnorm === $n || str_contains($lnorm, $n) || str_contains($n, $lnorm)) {
            return '(layout: ' . $lnames[0] . ')';
        }
    }
    // 4. loose substring on normalized name against target pool
    foreach ($idx as $candidateNorm => $names) {
        if (strlen($candidateNorm) >= 4 && (str_contains($candidateNorm, $n) || str_contains($n, $candidateNorm))) {
            return $names[0];
        }
    }
    return null;
};

// --- Build rows ---
ksort($magentoUi);
$rows = [];
$gridCov = $gridTot = $formCov = $formTot = 0;
foreach ($magentoUi as $name => $ui) {
    $nebulaMatch = $match($name, $ui['kind']);
    $covered = $nebulaMatch !== null;
    if ($ui['kind'] === 'grid') {
        $gridTot++;
        if ($covered) {
            $gridCov++;
        }
    }
    if ($ui['kind'] === 'form') {
        $formTot++;
        if ($covered) {
            $formCov++;
        }
    }
    $rows[] = [
        'module'  => $ui['module'],
        'ui'      => $name,
        'kind'    => $ui['kind'],
        'nebula'  => $nebulaMatch,
    ];
}

// --- Emit Markdown ---
$out  = "# Magento → Nebula Coverage Matrix\n\n";
$out .= "_Scan date: " . date('Y-m-d') . "_\n\n";
$out .= "## Headlines\n\n";
$out .= "| | Magento | Nebula | Coverage |\n";
$out .= "|---|---:|---:|---:|\n";
$out .= "| **Grids (listings)** | $gridTot | " . count($nebulaGrids) . " | " . ($gridTot ? round($gridCov * 100 / $gridTot) : 0) . "% ($gridCov/$gridTot) |\n";
$out .= "| **Forms (edit/new)** | $formTot | " . count($nebulaForms) . " | " . ($formTot ? round($formCov * 100 / $formTot) : 0) . "% ($formCov/$formTot) |\n";
$out .= "| **Layout overrides** | — | " . count($nebulaLayouts) . " | — |\n";
$out .= "\n---\n\n";
$out .= "## By module\n\n";
$out .= "| Module | Magento UI Component | Kind | Covered | Nebula match |\n";
$out .= "|---|---|---|:-:|---|\n";

$byModule = [];
foreach ($rows as $r) {
    $byModule[$r['module']][] = $r;
}
ksort($byModule);
foreach ($byModule as $module => $mRows) {
    foreach ($mRows as $r) {
        $mark = $r['nebula'] !== null ? '✅' : '❌';
        $nebulaCell = $r['nebula'] !== null ? "`" . $r['nebula'] . "`" : '—';
        $modClean = str_replace('module-', '', $r['module']);
        $out .= "| $modClean | `" . $r['ui'] . "` | " . $r['kind'] . " | $mark | $nebulaCell |\n";
    }
}

// --- Nebula-only section (no Magento counterpart discovered) ---
$found = array_filter(array_column($rows, 'nebula'));
$out .= "\n---\n\n## Nebula definitions with no Magento UI counterpart\n\n";
$out .= "_(Nebula-native, or UI Component name couldn't be matched)_\n\n";
foreach ($nebulaGrids as $g) {
    if (!in_array($g, $found, true)) {
        $out .= "- grid/`$g`\n";
    }
}
foreach ($nebulaForms as $f) {
    if (!in_array($f, $found, true)) {
        $out .= "- form/`$f`\n";
    }
}

file_put_contents("$nebulaRoot/Component/docs/COVERAGE_MATRIX.md", $out);
echo "Wrote COVERAGE_MATRIX.md\n";
echo "Grids: $gridCov/$gridTot covered (" . ($gridTot ? round($gridCov * 100 / $gridTot) : 0) . "%)\n";
echo "Forms: $formCov/$formTot covered (" . ($formTot ? round($formCov * 100 / $formTot) : 0) . "%)\n";
