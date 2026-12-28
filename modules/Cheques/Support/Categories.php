<?php

namespace Modules\Cheques\Support;

use App\Jobs\Setting\CreateCategory;
use App\Models\Setting\Category;
use App\Traits\Jobs;

/**
 * Categories used for receipt/payment discounts (R-05).
 */
class Categories
{
    use Jobs;

    public const SALES_DISCOUNT = 'cheques-sales-discount';       // expense
    public const PURCHASE_DISCOUNT = 'cheques-purchase-discount'; // income

    public static function salesDiscount(): int
    {
        return (new static)->resolve(self::SALES_DISCOUNT, Category::EXPENSE_TYPE, '#ef4444');
    }

    public static function purchaseDiscount(): int
    {
        return (new static)->resolve(self::PURCHASE_DISCOUNT, Category::INCOME_TYPE, '#22c55e');
    }

    public function resolve(string $code, string $type, string $color): int
    {
        $id = Category::where('code', $code)->value('id');

        if ($id) {
            return $id;
        }

        $category = $this->dispatch(new CreateCategory([
            'company_id' => company_id(),
            'code' => $code,
            'name' => trans('cheques::general.categories.' . str_replace('cheques-', '', $code)),
            'type' => $type,
            'color' => $color,
            'enabled' => 1,
            'created_from' => 'cheques::install',
        ]));

        return $category->id;
    }
}
