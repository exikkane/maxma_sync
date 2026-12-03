<?php
/***************************************************************************
 *                             Larionov.tech                               *
 *                          https://larionov.tech                          *
 ***************************************************************************/

use PHPUnit\Framework\TestCase;
use Tygh\Addons\MaxmaSync\Helpers\FactoryBuilders\ApplyReturnRequestBuilder;
use Tygh\Addons\MaxmaSync\Repository\QueueRepository;
use Tygh\Addons\MaxmaSync\Repository\ReturnRepository;
use Tygh\Addons\MaxmaSync\Service\ReturnService;
use Tygh\Addons\MaxmaSync\Service\QueueLocks;
use Tygh\Lock\Factory;
use Tygh\Lock\Lock;
use Tygh\Tygh;

final class ReturnServiceTest extends TestCase
{
    public function testRmaHookEnqueuesOnlyTheSavedCompletedRefund(): void
    {
        require_once __DIR__ . '/fixtures/Registry.php';
        require_once DIR_ROOT . '/app/addons/maxma_sync/func.php';
        if (!class_exists(\Tygh\Enum\Addons\Rma\ReturnOperationStatuses::class)) {
            class_alias(TestReturnOperationStatuses::class, \Tygh\Enum\Addons\Rma\ReturnOperationStatuses::class);
        }

        $service = $this->createMock(ReturnService::class);
        $service->expects(self::once())->method('enqueueCompletedReturns')->with(120, [], 2);
        Tygh::$app['addons.maxma_sync.returns'] = $service;
        try {
            $data = ['change_return_status' => ['order_id' => 120, 'return_id' => 2]];
            fn_maxma_sync_rma_update_details_post($data, true, true, 'Y', [], '');
            fn_maxma_sync_rma_update_details_post($data, false, false, 'Y', ['status' => 'A'], '');
            fn_maxma_sync_rma_update_details_post($data, false, false, 'N', ['status' => 'C'], '');
            fn_maxma_sync_rma_update_details_post($data, false, true, 'Y', ['status' => 'C'], 'Y');
        } finally {
            unset(Tygh::$app['addons.maxma_sync.returns']);
        }
    }

    public function testCompletedReturnKeepsQuantityAndOneStableTransactionId(): void
    {
        $item = ['return_id' => 10, 'timestamp' => TIME, 'amount' => 3, 'sku' => 'A', 'product_id' => 1, 'price' => '99.95'];
        $repo = $this->createMock(ReturnRepository::class);
        $repo->method('getCompletedItems')->with(20, 10)->willReturn([$item]);
        $queue = $this->createMock(QueueRepository::class);
        $lock = $this->createMock(Lock::class);
        $lock->expects(self::exactly(3))->method('acquire')->willReturnOnConsecutiveCalls(false, true, true);
        $lock->expects(self::once())->method('wait')->willReturn(true);
        $lock->expects(self::exactly(2))->method('release');
        $factory = $this->createMock(Factory::class);
        $factory->expects(self::exactly(2))->method('createLock')->with('maxma_sync:returns:20', 60.0)->willReturn($lock);
        $payloads = [];
        $queue->method('hasReturn')->willReturnCallback(static function (int $id) use (&$payloads): bool {
            return isset($payloads[$id]);
        });
        $queue->expects(self::once())->method('add')->willReturnCallback(
            static function (string $type, int $id, array $payload) use (&$payloads): int {
                self::assertSame('applyReturn', $type);
                $payloads[$id] = $payload;
                return $id;
            }
        );

        $service = new ReturnService($repo, $queue, new QueueLocks($factory));
        $service->enqueueCompletedReturns(20, [], 10);
        $service->enqueueCompletedReturns(20, [], 10);
        $payload = $payloads[10];
        self::assertSame(10, $payload['returnId']);
        self::assertSame(20, $payload['purchaseId']);
        self::assertMatchesRegularExpression('/^cscart-rma-[a-f0-9]{32}$/', $payload['transactionId']);
        self::assertArrayNotHasKey('refundAmount', $payload);
        $transaction = (new ApplyReturnRequestBuilder())->build($payload)->getTransaction();
        self::assertSame($payload['transactionId'], $transaction->getId());
        self::assertSame('20', $transaction->getPurchaseId());
        self::assertNull($transaction->getRefundAmount());
        self::assertSame(3, $transaction->getItems()[0]->getItemCount());
    }
}

final class TestReturnOperationStatuses
{
    public const COMPLETED = 'C';
}
