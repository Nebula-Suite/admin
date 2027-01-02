<?php

declare(strict_types=1);

/**
 * Nebula - the rows problem-screens.spec.ts works on. No admin screen can make them: a failed bulk
 * operation and a newsletter problem only come from a queue that went wrong.
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/problem-rows.php bulk-setup <admin user>   (prints the bulk uuid)
 *   php tests/playwright/fixtures/problem-rows.php bulk-open <uuid>          (prints how many operations are open)
 *   php tests/playwright/fixtures/problem-rows.php bulk-teardown <uuid>
 *   php tests/playwright/fixtures/problem-rows.php newsletter-setup <stamp>
 *   php tests/playwright/fixtures/problem-rows.php newsletter-status <email> (prints the subscriber status)
 *   php tests/playwright/fixtures/problem-rows.php newsletter-teardown <stamp>
 */

require (require __DIR__ . '/magento-root.php');

use Magento\AsynchronousOperations\Api\Data\OperationInterface;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Newsletter\Model\Subscriber;

/** Retry needs a topic Magento knows. Without a block id the operation can do nothing. */
const RETRY_TOPIC = 'async.magento.cms.api.blockrepositoryinterface.deletebyid.delete';

[, $mode, $argument] = $argv + [null, '', ''];
$modes = ['bulk-setup', 'bulk-open', 'bulk-teardown', 'newsletter-setup', 'newsletter-status', 'newsletter-teardown'];
if (!in_array($mode, $modes, true) || $argument === '') {
    fwrite(STDERR, 'usage: problem-rows.php ' . implode('|', $modes) . " <argument>\n");
    exit(2);
}

$resource = Bootstrap::create(BP, $_SERVER)->getObjectManager()->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = static fn (string $name): string => $resource->getTableName($name);

switch ($mode) {
    case 'bulk-setup':
        $userId = $db->fetchOne('SELECT user_id FROM ' . $table('admin_user') . ' WHERE username = ?', [$argument]);
        if (!$userId) {
            fwrite(STDERR, "no admin user named {$argument}\n");
            exit(1);
        }
        $uuid = sprintf('%s-%s-4%s-8%s-%s', ...array_map(
            static fn (int $length): string => substr(bin2hex(random_bytes(8)), 0, $length),
            [8, 4, 3, 3, 12]
        ));
        $db->insert($table('magento_bulk'), [
            'uuid' => $uuid,
            'user_id' => $userId,
            'user_type' => 2,
            'description' => 'Nebula Playwright retry',
            'operation_count' => 2,
        ]);
        foreach ([1, 2] as $key) {
            $db->insert($table('magento_operation'), [
                'operation_key' => $key,
                'bulk_uuid' => $uuid,
                'topic_name' => RETRY_TOPIC,
                'serialized_data' => '{}',
                'status' => OperationInterface::STATUS_TYPE_RETRIABLY_FAILED,
                'error_code' => 1205,
                'result_message' => 'Nebula Playwright lock timeout',
            ]);
        }
        echo $uuid . "\n";
        break;

    case 'bulk-open':
        echo $db->fetchOne(
            'SELECT COUNT(*) FROM ' . $table('magento_operation') . ' WHERE bulk_uuid = ? AND status = ?',
            [$argument, OperationInterface::STATUS_TYPE_OPEN]
        ) . "\n";
        break;

    case 'bulk-teardown':
        $db->delete($table('queue_message'), ['topic_name = ?' => RETRY_TOPIC, 'body LIKE ?' => "%{$argument}%"]);
        $db->delete($table('magento_acknowledged_bulk'), ['bulk_uuid = ?' => $argument]);
        $db->delete($table('magento_bulk'), ['uuid = ?' => $argument]);
        break;

    case 'newsletter-setup':
        $db->insert($table('newsletter_template'), [
            'template_code' => "pw-{$argument}",
            'template_subject' => "pw-{$argument}",
            'template_type' => 2,
        ]);
        $db->insert($table('newsletter_queue'), [
            'template_id' => $db->lastInsertId($table('newsletter_template')),
            'newsletter_subject' => "pw-{$argument}",
        ]);
        $queueId = $db->lastInsertId($table('newsletter_queue'));
        foreach (['unsubscribe', 'delete'] as $name) {
            $db->insert($table('newsletter_subscriber'), [
                'store_id' => 1,
                'subscriber_email' => "pw-{$name}-{$argument}@example.invalid",
                'subscriber_status' => Subscriber::STATUS_SUBSCRIBED,
            ]);
            $db->insert($table('newsletter_problem'), [
                'subscriber_id' => $db->lastInsertId($table('newsletter_subscriber')),
                'queue_id' => $queueId,
                'problem_error_code' => 550,
                'problem_error_text' => "Nebula Playwright {$name}",
            ]);
        }
        break;

    case 'newsletter-status':
        echo $db->fetchOne(
            'SELECT subscriber_status FROM ' . $table('newsletter_subscriber') . ' WHERE subscriber_email = ?',
            [$argument]
        ) . "\n";
        break;

    case 'newsletter-teardown':
        // The queue and the problems go with the template.
        $db->delete($table('newsletter_template'), ['template_code = ?' => "pw-{$argument}"]);
        $db->delete($table('newsletter_subscriber'), ['subscriber_email LIKE ?' => "pw-%-{$argument}@example.invalid"]);
        break;
}
