<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Haccp\RawMaterialLibrary;
use Illuminate\View\View;

/**
 * HACCP center: the raw-material library behind the plans' «مكونات المواد الخام» picker, as read-only cards
 * (category, allergens, halal certificate, hazards, storage, acceptance criteria and the products using it).
 */
class RawMaterialLibraryController extends Controller
{
    public function index(RawMaterialLibrary $library): View
    {
        $materials = $library->catalogue();
        $codes = array_values(array_unique(array_merge(...array_column($materials, 'products'))));

        return view('admin.haccp.raw-materials', [
            'materials' => $materials,
            'categories' => $library->categories(),
            'productNames' => Product::query()->whereIn('code', $codes)->whereNull('client_id')->get(['code', 'name'])
                ->mapWithKeys(fn (Product $product): array => [$product->code => $product->name])
                ->all(),
        ]);
    }
}
