<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Partner;
use App\Models\Product;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(): View
    {
        return view('admin.dashboard', [
            'productCount' => Product::count(),
            'activeProductCount' => Product::active()->count(),
            'categoryCount' => Category::count(),
            'partnerCount' => Partner::count(),
            'activePartnerCount' => Partner::where('status', 'active')->count(),
        ]);
    }
}
