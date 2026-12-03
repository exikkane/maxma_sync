<?php
/***************************************************************************
 *                             Larionov.tech                               *
 *                          https://larionov.tech                          *
 ***************************************************************************/

namespace Tygh\Addons\MaxmaSync\Repository;

use Tygh\Enum\Addons\Rma\ReturnOperationStatuses;

class ReturnRepository
{
    /**
     * Fetch accepted items of completed refund requests.
     *
     * @return list<array{return_id: int|string, product_id: int|string, sku: string|null, amount: int|string}>
     */
    public function getCompletedItems(int $order_id, ?int $return_id = null): array
    {
        $requested_return = $return_id === null ? '' : db_quote(' AND r.return_id = ?i', $return_id);
        /** @var list<array{return_id: int|string, product_id: int|string, sku: string|null, amount: int|string}> $items */
        $items = db_get_array(
            "SELECT r.return_id, i.product_id, COALESCE(NULLIF(d.product_code, ''), p.product_code) AS sku, i.amount"
            . ' FROM ?:rma_returns AS r'
            . ' INNER JOIN ?:rma_return_products AS i ON i.return_id = r.return_id'
            . ' INNER JOIN ?:rma_properties AS a ON a.property_id = r.action AND a.update_totals_and_inventory = ?s'
            . ' LEFT JOIN ?:order_details AS d ON d.order_id = r.order_id AND d.item_id = i.item_id'
            . ' LEFT JOIN ?:products AS p ON p.product_id = i.product_id'
            . ' WHERE r.order_id = ?i AND r.status = ?s AND i.type = ?s AND i.amount > 0'
            . $requested_return
            . ' ORDER BY r.return_id, i.item_id',
            'Y',
            $order_id,
            ReturnOperationStatuses::COMPLETED,
            ReturnOperationStatuses::APPROVED
        );
        return $items;
    }
}
