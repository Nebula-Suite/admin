<?php

declare(strict_types=1);

namespace Nebula\Component\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Component\Api\V1\JsPhrasesProviderInterface;

/**
 * The strings the TypeScript layer shows, translated server-side.
 *
 * Nebula's PHP and templates go through `__()`; the compiled bundles could not,
 * so every toast, confirm dialog and validation message in `ts/` was English on
 * every locale. This is the other half of `t()` in `ts/i18n.ts`: the dictionary
 * is emitted as `window.NebulaI18n` and `t()` looks its argument up there.
 *
 * WHY THE SOURCE STRING IS THE KEY. Magento's own `$.mage.__` works this way,
 * and it means a missing entry degrades to English rather than to a raw key
 * like `grid.row_saved` leaking onto the screen. It also means `t('Row saved.')`
 * reads as the sentence it produces.
 *
 * WHY THE LIST LIVES HERE. `bin/magento i18n:collect-phrases` scans PHP and
 * PHTML for `__()`; it cannot see a `.ts` file. A string only becomes
 * translatable by being written as `__()` in PHP, so this class is what puts
 * every TS string into the CSV. `TranslationsDriftTest` reads the real `ts/`
 * sources and fails when a `t()` call has no entry here, because the failure
 * mode otherwise is silent: the string simply stays English and nobody
 * notices until a translator asks where it is.
 *
 * @see \Nebula\Component\Test\Unit\ViewModel\TranslationsDriftTest
 */
class Translations implements ArgumentInterface
{
    /**
     * Third-party strings, contributed through `di.xml`.
     *
     * {@see JsPhrasesProviderInterface} — the seam that lets a module's own
     * admin JavaScript translate through `window.Nebula.t()`. Kept apart from
     * {@see phrases()} because the drift guard reads that list against Nebula's
     * own `ts/` sources; a vendor's strings belong to the vendor's CSV, not to
     * that comparison.
     *
     * @param array<string, JsPhrasesProviderInterface> $providers
     */
    public function __construct(private readonly array $providers = [])
    {
    }

    /**
     * Every string `t()` is called with in the shipped bundles.
     *
     * Grouped by where it appears, so adding a feature has an obvious place to
     * add its strings. Order within a group does not matter.
     *
     * @return array<int, \Magento\Framework\Phrase>
     */
    private function phrases(): array
    {
        return [
            // --- Grid: mass actions, row actions, saved views ---
            __('Something went wrong.'),
            __('Discard your unsaved changes?'),
            // The picker filter says an unreachable or refused search out loud;
            // an empty list would read as "no such category", which is a
            // different answer and a wrong one.
            __('Search is unavailable.'),

            // --- Dialogs: prompt + the acknowledge/discard confirms (#90) ---
            __('Save'),
            __('OK'),
            __('Rename view'),
            __('View name'),
            __('Rename'),
            __('Enter a name for this view.'),
            __('Delete this view?'),
            __('“%1” will be removed for you. Other users keep theirs.'),
            __('Are you sure?'),
            __('Discard'),
            __('The order you arranged will be lost.'),
            __('Replace the order you arranged?'),
            __('Applying an automatic order replaces the order you arranged.'),
            __('Replace order'),
            __('Replace your text?'),
            __('Loading a default text replaces the subject, content and styles you have typed.'),
            __('Replace'),
            __('Delete this email template?'),
            __('This cannot be undone.'),
            __("Loading this store's header and footer will replace what you have edited."),
            __('Delete media'),

            // --- Partial reload (Update Qty's / Update Totals) ---
            __('Could not update.'),
            __('Could not update. The request did not complete.'),
            __('Could not update. The server returned %1.'),

            // --- Developer-mode notice for swallowed legacy calls (inert-notice.ts) ---
            __('%1 legacy call(s) swallowed on this page: %2. Details are in the console.'),
            // --- Forms and validation ---
            __('Please enter a valid number in this field.'),
            __('Please enter a positive or negative non-decimal number.'),
            __('Please enter a number 0 or greater in this field.'),
            __('Please enter a number greater than 0 in this field.'),
            __('Please enter valid email addresses, separated by commas.'),
            __('Please use only visible characters and spaces. The colon character is not allowed.'),
            __('Please enter a valid URL. Protocol is required (http://, https:// or ftp://).'),
            __('HTML tags are not allowed.'),
            __('Please use only letters (a-z or A-Z) or numbers (0-9) in this field.'),
            __('Please use letters only (a-z or A-Z) in this field.'),
            __('Please do not end the value with a hyphen.'),
            __('Please enter a number in the range {param}.'),
            __('This field'),
            // Singular and plural are separate entries rather than one string
            // with a count: a language whose plural rule is not "n != 1" cannot
            // be served by picking between two English forms in TypeScript.
            __('%1 error found. Please fix before saving.'),
            __('%1 errors found. Please fix before saving.'),

            // --- Confirm dialog defaults ---
            __('Confirm'),
            __('Cancel'),
            __('Go back'),
            __('Delete'),
            __('Are you sure you want to do this?'),
            // Title for the legacy `deleteConfirm()` global in vendor-compat.ts. The message
            // beside it comes from the vendor onclick string and is already translated there.
            __('Please confirm'),

            // The full-screen save overlay's label. It was hardcoded English
            // until 2026-08-03 for a structural reason rather than an oversight:
            // it lived inside an inline-styled HTML string in ts/form.ts, which
            // neither i18n:collect-phrases nor a reviewer's eye ever reaches.
            __('Saving…'),

            // --- Toast chrome ---
            __('Notifications'),
            __('Pause'),
            __('Resume'),
            __('Close'),

            // --- Media: picker, gallery, image field, image editor ---
            __('Upload failed.'),
            __('Unable to load folders.'),
            __('Unable to load media contents.'),
            __('Unable to load media.'),
            __('Unable to upload the image.'),
            __('Unable to upload the file.'),
            __('Unable to create the folder.'),
            __('Unable to rename the folder.'),
            __('Unable to delete the folder.'),
            __('Unable to delete the image.'),
            __('Select an allowed folder such as /wysiwyg before uploading.'),
            __('Select an allowed folder such as /wysiwyg before creating a subfolder.'),
            __('URL copied to clipboard.'),
            // Media index freshness, shown next to the pager.
            __('just now'),
            __('%1 minutes ago'),
            __('%1 hours ago'),
            __('%1 days ago'),
            __('Unable to copy the URL.'),
            __('Alternative text saved.'),
            __('Unable to save the alternative text.'),
            __('Image moved.'),
            __('%1 images moved.'),
            __('Unable to move the images.'),
            __('Image renamed.'),
            __('Rename failed.'),
            __('Delete failed.'),
            __('Delete media'),
            __('Delete'),
            __('Delete this folder and everything in it? This cannot be undone.'),
            __('Close preview'),

            // --- Directive pickers (variables and widgets) ---
            __('Directive request failed.'),
            __('No variables found.'),
            __('Widget request failed.'),
            __('Unable to load widget types.'),
            __('Unable to load widget parameters.'),
            __('Unable to build the widget directive.'),

            // --- WYSIWYG ---
            __('Insert Variable'),
            __('Insert Widget'),
            __('Heading'),
            __('Text alignment'),
            __('Nothing to translate yet.'),
            __('Translation failed.'),
            __('Field translated.'),

            // --- Email editor (ts/pages/email-editor.ts) ---
            __('Email template saved.'),
            __('Could not save the email template.'),
            __('Enter a valid email address.'),
            __('Sending…'),
            __('Test email sent.'),
            __('Could not send the test email.'),
            __('Could not reach the server.'),
            __('Reset to the default.'),
            __('Could not reset to the default.'),
            __('Email template deleted.'),
            __('Could not delete the email template.'),
            __('Delete this email template? This cannot be undone.'),
            __("Discard unsaved changes and load this store's header/footer?"),
            __('layout'),
            __('table layout'),
            __('image'),
            __('styles'),
            __('email header'),
            __('email footer'),
            __('order items'),
            __('item list'),
            __('block content'),
            __('a translation that Magento cannot read and prints as nothing'),
            __('store link'),
            __('variable %1'),
            __('setting %1'),
            __('custom variable %1'),
            __('heading'),
            __('paragraph'),
            __('list item'),
            __('table cell'),
            __('link'),
            __('tooltip or description'),
            __('text'),
            __('Repeated: %1'),
            __('Shown when %1 is not set'),
            __('Shown only when %1 is set'),
            __('Not changed. This text cannot be empty.'),
            __('Not changed. This text cannot hold one of the characters you typed.'),
            __('Not changed. This text would break the template.'),
            __('Sentence'),
            __('Text %1 of %2'),
            __('Locked: %1'),
            __('This template has no text to edit.'),

            // --- Email header/footer design page (ts/pages/email-design.ts) ---
            __('Header and footer saved.'),
            __('Could not save the header and footer.'),
            __('Reset this to the theme default? This cannot be undone.'),

            // --- Attribute sets ---
            __('Delete this group?'),
            __('Delete group'),
            __('Delete this attribute set?'),
            __('Delete set'),

            // --- Custom options and bundle options ---
            __('Delete this option?'),
            __('It is removed from the product when you save.'),
            __('Delete option'),
            __('Option title is required'),
            __('Add at least one value with a title'),
            __('Value SKUs must be unique'),
            __('%1 is also used by the option %2.'),

            // --- Configurable variations editor ---
            __('All variations'),
            __('The upload failed.'),
            __('The upload failed. Check your connection and try again.'),
            __('Its %1 is not one of the selected values.'),
            __('%1 already holds this combination.'),
            __('This product is already a variation.'),
            __('The search failed. Check your connection and try again.'),
            __('The attribute list could not be refreshed.'),
            __('Enter a value.'),
            __('%1 already has the value %2.'),
            __('Values cannot be added here.'),
            __('The value could not be created.'),
            __('The value could not be created. Check your connection and try again.'),
            __('Enter a SKU.'),
            __('The SKU %1 is used by more than one variation.'),
            __('Enter a name.'),
            __('Price must be zero or more.'),
            __('Quantity must be a number.'),
            __('Weight must be zero or more.'),
            __('Choose at least one value for %1, or remove the attribute.'),
            __('Some variations need attention.'),

            // --- Rule conditions tree (cart price rules, catalog rules) ---
            // The tree is built as HTML strings in ts/rule-editor.ts, so every
            // word an admin reads on a cart price rule's Conditions tab came
            // from here and nowhere else. ALL/ANY/TRUE/FALSE are listed because they
            // are read as words in the sentence "If ALL of these conditions are
            // TRUE", not as enum values — core translates them too.
            __('Loading conditions...'),
            __('If'),
            __('ALL'),
            __('ANY'),
            __('of these conditions are'),
            __('TRUE'),
            __('FALSE'),
            __('-- select --'),
            __('Condition'),
            __('Group'),
            __('Remove'),
            __('Remove group'),
            __('Products'),
            // The value picker's button, and the placeholder chip a condition shows
            // before anything is picked.
            __('Choose'),
            __('Not set'),

            // --- Order create: Configure dialog ---
            __('Product %1 of %2'),
            __('The cart line could not be loaded.'),
            __('The cart line could not be updated.'),
            __('Choose a value for %1.'),
            __('This combination is not available.'),
            __('Choose a product for %1.'),
            __('Enter a quantity for at least one product.'),
            __('Choose at least one link.'),
            __('Fill in %1.'),
            __('%1 takes at most %2 characters.'),
            __('%1 takes a file, which cannot be attached from the order screen.'),

            // --- Category merchandiser ---
            __('%1 moved, %2 added, %3 removed'),
            __('%1 moved to position %2 of %3.'),
            __('%1 removed from the category.'),
            __('%1 products removed from the category.'),
            __('%1 selected.'),
            __('%1 products moved to position %2.'),
            __('%1 added to the category.'),
            __('%1 is already in this category.'),
            __('%1 products found.'),
            __('Product order saved.'),
            __('You have unsaved changes. Leave without saving them?'),
            __('Remove %1 from this category'),
            __('Remove from category'),
            __('Remove'),
            __('%1 will be taken out of this category straight away. The category\'s Cancel button will not put it back.'),
            __('Changes discarded.'),
            __('This discards your unsaved changes. Continue?'),
            __('Applying an automatic order replaces the order you arranged. Continue?'),
            __('Undone.'),
            __('Redone.'),
            __('Disabled'),
            __('Not visible'),
            __('Out of stock'),
            __('Configurable'),
            __('Bundle'),
            __('Grouped'),
            __('Virtual'),
            __('Downloadable'),

            // --- Downloadable links and samples ---
            __('Enter a title for this link.'),
            __('Enter a title for this sample.'),
            __('Price must be zero or more.'),
            __('Max downloads must be a whole number, zero or more.'),
            __('Some downloadable links or samples need attention.'),
            __('Enter a URL.'),
            __('Enter a full URL starting with http:// or https://.'),
            __('The domain %1 is not on the list of allowed download domains. Add it with bin/magento downloadable:domains:add.'),
            __('Upload a file.'),
            __('Remove this link?'),
            __('Remove this sample?'),
            __('It is deleted when you save the product. Customers who already bought it keep their copy.'),
            __('%1: %2'),
            __('Link %1'),
            __('Sample %1'),
            __('%1: the stored file is missing from disk.'),
            __('%1 is free while links are sold separately.'),
            __('%1 link has a price, but links are not sold separately, so customers pay the product price only.'),
            __('%1 links have a price, but links are not sold separately, so customers pay the product price only.'),
            __('Two or more links are called "%1".'),
            __('Two or more samples are called "%1".'),
            __('The upload failed (HTTP %1).'),
            __('The upload failed.'),
            __('The upload failed. Check your connection and try again.'),

            // --- Login as Customer ---
            __('The server refused the request (%1).'),
            __('The session could not be started.'),
            __('Your browser blocked the new tab. Allow pop-ups for this site and try again.'),
            __('The session could not be ended.'),
            __('The customer session has ended.'),
            __('The preference could not be saved.'),
            __('Saved.'),

            // --- Chrome ---
            __('Sidebar navigation'),
            __('Select a product for this review.'),
        ];
    }

    /**
     * The dictionary the page emits.
     *
     * Entries that translate to themselves are dropped, so an en_US install
     * ships `{}` and pays nothing for the mechanism — `t()` already falls back
     * to its argument.
     *
     * @return array<string, string>
     */
    public function getDictionary(): array
    {
        $dictionary = [];

        foreach ($this->allPhrases() as $phrase) {
            $source = $phrase->getText();
            $translated = (string) $phrase;

            if ($translated !== $source) {
                $dictionary[$source] = $translated;
            }
        }

        return $dictionary;
    }

    /**
     * Nebula's own phrases followed by every provider's, in binding order. A
     * later phrase for the same source string wins, which lets a module
     * override Nebula's wording for a key it also uses.
     *
     * @return array<int, \Magento\Framework\Phrase>
     */
    private function allPhrases(): array
    {
        $phrases = $this->phrases();

        foreach ($this->providers as $provider) {
            if ($provider instanceof JsPhrasesProviderInterface) {
                $phrases = array_merge($phrases, array_values($provider->phrases()));
            }
        }

        return $phrases;
    }

    /**
     * The source strings, for the drift guard. Not used by the template.
     *
     * @return array<int, string>
     */
    public function getSourceStrings(): array
    {
        return array_map(static fn ($phrase): string => $phrase->getText(), $this->phrases());
    }
}
