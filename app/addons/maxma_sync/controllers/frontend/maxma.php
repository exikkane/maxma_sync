<?php
/***************************************************************************
 *                             Larionov.tech                               *
 *                          https://larionov.tech                          *
 ***************************************************************************/

use Tygh\Addons\MaxmaSync\Service\QueueService;
use Tygh\Tygh;

defined('BOOTSTRAP') or die('Access denied');

/** @var string $mode */
if (PHP_SAPI !== 'cli' || !defined('CONSOLE') || $mode !== 'process_queue') {
    return [CONTROLLER_STATUS_DENIED];
}

try {
    /** @var QueueService $queue_service */
    $queue_service = Tygh::$app['addons.maxma_sync.queue'];
    $queue_service->processQueue();
    exit(0);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
