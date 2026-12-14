<?php

namespace App\Services\Catalog;

use App\Models\PartnerProduct;
use App\Models\Product;
use Illuminate\Support\Str;

class CatalogCodeGenerator
{
    public function temporaryProductCode(): string
    {
        return 'TMP-'.Str::upper((string) Str::uuid());
    }

    public function productCode(Product $product): string
    {
        $categoryName = (string) $product->category()->value('name');
        $words = preg_split('/[^a-z0-9]+/i', trim($categoryName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $prefix = implode('', array_map(
            static fn (string $word): string => strtoupper(substr($word, 0, 1)),
            $words
        ));
        $prefix = substr(preg_replace('/[^A-Z0-9]/', '', $prefix) ?: '', 0, 3) ?: 'PRD';
        $base = sprintf('FG-%s-%03d', $prefix, $product->id);
        $code = $base;

        while (Product::withTrashed()->where('code', $code)->where('id', '!=', $product->id)->exists()) {
            $code = $base.'-'.Str::upper(Str::random(4));
        }

        return $code;
    }

    public function offerCode(PartnerProduct $offer): string
    {
        return sprintf('FG-P%03d-M%03d-O%03d', $offer->product_id, $offer->partner_id, $offer->id);
    }
}
