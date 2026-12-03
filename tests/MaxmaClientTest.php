<?php
/***************************************************************************
 *                             Larionov.tech                               *
 *                          https://larionov.tech                          *
 ***************************************************************************/

use CloudLoyalty\Api\Client;
use CloudLoyalty\Api\Exception\TransportException;
use PHPUnit\Framework\TestCase;
use Tygh\Addons\MaxmaSync\Service\MaxmaClient;

final class MaxmaClientTest extends TestCase
{
    public function testItemsOnlyRefundKeepsTheTransactionIdWithoutASentAmount(): void
    {
        $sdk = $this->getMockBuilder(Client::class)->onlyMethods(['sendRawRequest'])->getMock();
        $sdk->expects(self::once())->method('sendRawRequest')->willReturnCallback(static function (string $path, string $body): string {
            self::assertSame('apply-return', $path);
            $transaction = json_decode($body, true, 512, JSON_THROW_ON_ERROR)['transaction'];
            self::assertSame('cscart-rma-123', $transaction['id']);
            self::assertSame('120', $transaction['purchaseId']);
            self::assertSame([['sku' => 'TEST', 'itemCount' => 1]], $transaction['items']);
            self::assertArrayNotHasKey('refundAmount', $transaction);
            return '{"confirmation":{"refundId":"cscart-rma-123","refundAmount":95.72}}';
        });
        $client = new MaxmaClient(['api_key' => 'local-fixture'], $sdk);
        $response = $client->applyReturn([
            'returnId' => 2,
            'transactionId' => 'cscart-rma-123',
            'purchaseId' => 120,
            'executedAt' => TIME,
            'items' => [['sku' => 'TEST', 'itemCount' => 1]],
        ]);
        self::assertSame(95.72, $response->getConfirmation()->getRefundAmount());
    }

    public function testEmptyOrderResponseIsAnUnknownOutcome(): void
    {
        $sdk = $this->getMockBuilder(Client::class)->onlyMethods(['sendRawRequest'])->getMock();
        $sdk->method('sendRawRequest')->willReturn('{}');
        $client = new MaxmaClient(['api_key' => 'local-fixture'], $sdk);
        $this->expectException(TransportException::class);
        $client->setOrder(['orderId' => '20', 'calculationQuery' => [
            'client' => ['phoneNumber' => '+79990000000'],
            'shop' => ['code' => 'test', 'name' => 'Test'],
            'rows' => [], 'applyBonuses' => 0, 'collectBonuses' => 0,
        ]]);
    }

    public function testMalformedCalculationIsAnUnknownOutcome(): void
    {
        $sdk = $this->getMockBuilder(Client::class)->onlyMethods(['sendRawRequest'])->getMock();
        $sdk->method('sendRawRequest')->willReturn('{"calculationResult":{"rows":"bad"}}');
        $client = new MaxmaClient(['api_key' => 'local-fixture'], $sdk);
        $this->expectException(TransportException::class);
        $client->calculatePurchase(['calculationQuery' => [
            'shop' => ['code' => 'test', 'name' => 'Test'],
            'rows' => [], 'applyBonuses' => 0, 'collectBonuses' => 0,
        ]]);
    }
}
