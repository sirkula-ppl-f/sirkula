<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReferencePriceStatus;
use App\Http\Controllers\Admin\Concerns\ListsMasterData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreReferencePriceRequest;
use App\Services\ReferencePriceQuery;
use App\Services\ReferencePriceService;
use App\Support\IndonesianFormat;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin menerbitkan harga acuan dan melihat riwayatnya.
 *
 * Riwayat append-only: sengaja tidak ada edit, update, atau destroy.
 */
class ReferencePriceController extends Controller
{
    use ListsMasterData;

    /**
     * Filter riwayat: parameter query string => key filter ReferencePriceQuery::paginateHistory().
     */
    private const FILTER_KEYS = [
        'material' => 'material',
        'provinsi' => 'region',
        'dari' => 'from',
        'sampai' => 'until',
    ];

    public function __construct(
        private ReferencePriceService $prices,
        private ReferencePriceQuery $query,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $filters = [
            'material' => $this->queryId($request, 'material'),
            'provinsi' => $this->queryId($request, 'provinsi'),
            'dari' => $this->queryDate($request, 'dari'),
            'sampai' => $this->queryDate($request, 'sampai'),
        ];

        $prices = $this->query->paginateHistory($this->serviceFilters($filters, self::FILTER_KEYS));

        return $this->redirectIfPageEmpty($request, $prices) ?? view('admin.reference-prices.index', [
            'prices' => $prices,
            'filters' => $filters,
            'materials' => $this->query->materialFilterOptions(),
            'provinces' => $this->query->provinceOptions(),
            'today' => $this->prices->today(),
        ]);
    }

    /**
     * Bila form dikirim ulang karena validasi gagal, tampilkan harga yang sedang berlaku untuk
     * material + provinsi yang tadi dipilih (dirender server, tanpa AJAX).
     */
    public function create(Request $request): View
    {
        return view('admin.reference-prices.create', [
            'materials' => $this->query->activeMaterialOptions(),
            'provinces' => $this->query->provinceOptions(),
            'selection' => $this->query->currentForSelection($request->old('material_id'), $request->old('region_id')),
            'today' => $this->prices->today(),
            'minDate' => CarbonImmutable::parse(ReferencePriceService::MIN_EFFECTIVE_DATE),
            'maxDate' => $this->prices->maxEffectiveDate(),
        ]);
    }

    public function store(StoreReferencePriceRequest $request): RedirectResponse
    {
        $price = $this->prices->publish($request->validated(), $request->user());
        $price->loadMissing(['material', 'region']);

        $key = $price->effective_date->greaterThan($this->prices->today())
            ? ReferencePriceStatus::Scheduled->value
            : 'published';

        return redirect()->route('admin.reference-prices.index')
            ->with('status', __("reference-prices.flash.{$key}", [
                'material' => $price->material->name,
                'region' => $price->region->name,
                'price' => IndonesianFormat::pricePerKg($price->price_per_kg),
                'date' => IndonesianFormat::date($price->effective_date),
            ]));
    }
}
