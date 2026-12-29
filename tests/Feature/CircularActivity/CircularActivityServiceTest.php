<?php

namespace Tests\Feature\CircularActivity;

use App\Enums\ListingType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\CircularActivityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CircularActivityServiceTest extends TestCase
{
    use RefreshDatabase;

    private CircularActivityService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CircularActivityService::class);
    }

    public function test_hanya_menghitung_pesanan_lunas_dan_mengisolasi_antar_warga(): void
    {
        $warga = User::factory()->create();
        $lawan = User::factory()->create();
        $orangLain = User::factory()->create();

        // Pesanan lunas milik warga (harus dihitung)
        $paidOrder = Order::factory()->paid()->create([
            'buyer_id' => $warga->id,
            'seller_id' => $lawan->id,
            'total' => 50_000,
        ]);
        OrderItem::factory()->recyclable(5.00)->create([
            'order_id' => $paidOrder->id,
            'quantity' => 2,
            'unit_price' => 25_000,
            'subtotal' => 50_000,
        ]);

        // Pesanan belum lunas milik warga (wajib diabaikan)
        foreach (['factoryPending', 'paymentReview', 'cancelled', 'expired'] as $state) {
            $nonPaidOrder = $state === 'factoryPending'
                ? Order::factory()->create(['buyer_id' => $warga->id, 'seller_id' => $lawan->id, 'total' => 99_000])
                : Order::factory()->{$state}()->create(['buyer_id' => $warga->id, 'seller_id' => $lawan->id, 'total' => 99_000]);

            OrderItem::factory()->recyclable(10.00)->create([
                'order_id' => $nonPaidOrder->id,
                'quantity' => 1,
                'subtotal' => 99_000,
            ]);
        }

        // Pesanan lunas milik orang lain (wajib diabaikan)
        $otherOrder = Order::factory()->paid()->create([
            'buyer_id' => $orangLain->id,
            'seller_id' => $lawan->id,
            'total' => 120_000,
        ]);
        OrderItem::factory()->recyclable(8.00)->create([
            'order_id' => $otherOrder->id,
            'quantity' => 1,
            'subtotal' => 120_000,
        ]);

        $result = $this->service->summarize($warga);

        $this->assertSame(1, $result['summary']['total_paid_orders']);
        $this->assertSame(2, $result['summary']['total_items_quantity']);
        $this->assertSame(50_000, $result['summary']['total_amount']);
        $this->assertSame(10.0, $result['summary']['known_weight_kg']);
        $this->assertSame(1, $result['by_type'][ListingType::Recyclable->value]['orders_count']);
    }

    public function test_satu_pesanan_dengan_banyak_item_tidak_dihitung_ganda(): void
    {
        $warga = User::factory()->create();
        $pembeli = User::factory()->create();

        $order = Order::factory()->paid()->create([
            'seller_id' => $warga->id,
            'buyer_id' => $pembeli->id,
            'total' => 95_000,
        ]);

        // Dua item berbeda dengan tipe sama (PRELOVED) di satu pesanan
        OrderItem::factory()->preloved(1.50)->create([
            'order_id' => $order->id,
            'quantity' => 1,
            'unit_price' => 30_000,
            'subtotal' => 30_000,
        ]);
        OrderItem::factory()->preloved()->withoutWeight()->create([
            'order_id' => $order->id,
            'quantity' => 2,
            'unit_price' => 20_000,
            'subtotal' => 40_000,
        ]);

        // Item ketiga bertipe UPCYCLE di pesanan yang sama
        OrderItem::factory()->upcycle(0.50)->create([
            'order_id' => $order->id,
            'quantity' => 1,
            'unit_price' => 25_000,
            'subtotal' => 25_000,
        ]);

        $result = $this->service->summarize($warga);

        $this->assertSame(1, $result['summary']['total_paid_orders']);
        $this->assertSame(4, $result['summary']['total_items_quantity']);
        $this->assertSame(95_000, $result['summary']['total_amount']);
        $this->assertSame(2.0, $result['summary']['known_weight_kg']);
        $this->assertSame(2, $result['summary']['items_with_weight_count']);
        $this->assertSame(1, $result['summary']['items_without_weight_count']);

        $preloved = $result['by_type'][ListingType::Preloved->value];
        $this->assertSame(1, $preloved['orders_count']);
        $this->assertSame(3, $preloved['quantity_total']);
        $this->assertSame(70_000, $preloved['subtotal_amount']);
        $this->assertSame(1.5, $preloved['known_weight_kg']);
        $this->assertSame(1, $preloved['items_without_weight_count']);
    }

    public function test_berat_tidak_diketahui_bernilai_null_dan_tidak_dianggap_nol(): void
    {
        $warga = User::factory()->create();
        $penjual = User::factory()->create();

        $order = Order::factory()->paid()->create([
            'buyer_id' => $warga->id,
            'seller_id' => $penjual->id,
            'total' => 45_000,
        ]);

        OrderItem::factory()->preloved()->withoutWeight()->create([
            'order_id' => $order->id,
            'quantity' => 2,
            'subtotal' => 45_000,
        ]);

        $result = $this->service->summarize($warga);

        $this->assertNull($result['summary']['known_weight_kg']);
        $this->assertSame(0, $result['summary']['items_with_weight_count']);
        $this->assertSame(1, $result['summary']['items_without_weight_count']);
        $this->assertNull($result['by_type'][ListingType::Preloved->value]['known_weight_kg']);
    }

    public function test_filter_periode_dan_peran_menyaring_data_sesuai_waktu_wib(): void
    {
        $nowWib = CarbonImmutable::create(2026, 11, 17, 10, 0, 0, CircularActivityService::TIMEZONE);
        $this->travelTo($nowWib);

        $warga = User::factory()->create();
        $rekan = User::factory()->create();

        // Bulan ini sebagai penjual
        $thisMonthSellerOrder = Order::factory()->paid($nowWib->subDays(2)->utc())->create([
            'seller_id' => $warga->id,
            'buyer_id' => $rekan->id,
            'total' => 40_000,
        ]);
        OrderItem::factory()->recyclable(4.00)->create([
            'order_id' => $thisMonthSellerOrder->id,
            'quantity' => 1,
            'subtotal' => 40_000,
        ]);

        // 2 bulan lalu sebagai pembeli (masuk last_3_months dan this_year, tidak masuk this_month)
        $twoMonthsAgoBuyerOrder = Order::factory()->paid($nowWib->subMonths(2)->utc())->create([
            'buyer_id' => $warga->id,
            'seller_id' => $rekan->id,
            'total' => 30_000,
        ]);
        OrderItem::factory()->upcycle(1.00)->create([
            'order_id' => $twoMonthsAgoBuyerOrder->id,
            'quantity' => 1,
            'subtotal' => 30_000,
        ]);

        // Tahun lalu (hanya masuk period 'all')
        $lastYearOrder = Order::factory()->paid($nowWib->subYear()->utc())->create([
            'buyer_id' => $warga->id,
            'seller_id' => $rekan->id,
            'total' => 20_000,
        ]);
        OrderItem::factory()->preloved(2.00)->create([
            'order_id' => $lastYearOrder->id,
            'quantity' => 1,
            'subtotal' => 20_000,
        ]);

        $thisMonth = $this->service->summarize($warga, CircularActivityService::PERIOD_THIS_MONTH);
        $this->assertSame(1, $thisMonth['summary']['total_paid_orders']);
        $this->assertSame(40_000, $thisMonth['summary']['total_amount']);

        $last3Months = $this->service->summarize($warga, CircularActivityService::PERIOD_LAST_3_MONTHS);
        $this->assertSame(2, $last3Months['summary']['total_paid_orders']);
        $this->assertSame(70_000, $last3Months['summary']['total_amount']);

        $onlySeller = $this->service->summarize($warga, CircularActivityService::PERIOD_ALL, CircularActivityService::ROLE_SELLER);
        $this->assertSame(1, $onlySeller['summary']['total_paid_orders']);
        $this->assertSame(4.0, $onlySeller['summary']['known_weight_kg']);

        $onlyBuyer = $this->service->summarize($warga, CircularActivityService::PERIOD_ALL, CircularActivityService::ROLE_BUYER);
        $this->assertSame(2, $onlyBuyer['summary']['total_paid_orders']);
        $this->assertSame(3.0, $onlyBuyer['summary']['known_weight_kg']);
    }

    public function test_grafik_bulanan_urut_kronologis_wib_dan_menangani_berat_null(): void
    {
        $nowWib = CarbonImmutable::create(2026, 11, 17, 10, 0, 0, CircularActivityService::TIMEZONE);
        $this->travelTo($nowWib);

        $warga = User::factory()->create();
        $rekan = User::factory()->create();

        // Pesanan dibayar pada 1 Nov 2026 pukul 01.30 WIB (= 31 Okt 2026 18.30 UTC) -> wajib masuk bucket Nov 2026
        $novOrder = Order::factory()->paid(CarbonImmutable::create(2026, 11, 1, 1, 30, 0, CircularActivityService::TIMEZONE)->utc())->create([
            'buyer_id' => $warga->id,
            'seller_id' => $rekan->id,
            'total' => 60_000,
        ]);
        OrderItem::factory()->recyclable(3.50)->create([
            'order_id' => $novOrder->id,
            'quantity' => 2,
            'subtotal' => 40_000,
        ]);
        OrderItem::factory()->preloved()->withoutWeight()->create([
            'order_id' => $novOrder->id,
            'quantity' => 1,
            'subtotal' => 20_000,
        ]);

        // Pesanan di bulan Sep 2026 hanya memiliki item tanpa berat (known_weight_kg harus null)
        $sepOrder = Order::factory()->paid(CarbonImmutable::create(2026, 9, 15, 14, 0, 0, CircularActivityService::TIMEZONE)->utc())->create([
            'seller_id' => $warga->id,
            'buyer_id' => $rekan->id,
            'total' => 25_000,
        ]);
        OrderItem::factory()->upcycle()->withoutWeight()->create([
            'order_id' => $sepOrder->id,
            'quantity' => 1,
            'subtotal' => 25_000,
        ]);

        $series = $this->service->monthlySeries($warga, 6);

        $this->assertCount(6, $series);
        $this->assertSame(['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'], array_column($series, 'month_key'));

        $sep = collect($series)->firstWhere('month_key', '2026-09');
        $this->assertSame(1, $sep['orders_count']);
        $this->assertNull($sep['known_weight_kg']);
        $this->assertSame(1, $sep['items_without_weight_count']);
        $this->assertSame(100, $sep['height_percent']);

        $oct = collect($series)->firstWhere('month_key', '2026-10');
        $this->assertSame(0, $oct['orders_count']);
        $this->assertNull($oct['known_weight_kg']);
        $this->assertSame(0, $oct['height_percent']);

        $nov = collect($series)->firstWhere('month_key', '2026-11');
        $this->assertSame(1, $nov['orders_count']);
        $this->assertSame(3, $nov['quantity_total']);
        $this->assertSame(7.0, $nov['known_weight_kg']);
        $this->assertSame(100, $nov['height_percent']);
    }

    public function test_grafik_melanjutkan_pesanan_setelah_batas_batch_dan_menjaga_filter_peran(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $paidAt = CarbonImmutable::now(CircularActivityService::TIMEZONE)->startOfMonth()->utc();
        Order::factory()->count(201)->paid($paidAt)->create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'total' => 1000,
        ]);

        $purchases = $this->service->monthlySeries($buyer, 1, CircularActivityService::ROLE_BUYER);
        $sales = $this->service->monthlySeries($buyer, 1, CircularActivityService::ROLE_SELLER);

        $this->assertSame(201, $purchases[0]['orders_count']);
        $this->assertSame(201_000, $purchases[0]['total_amount']);
        $this->assertSame(0, $sales[0]['orders_count']);
    }

    public function test_paginate_items_mengurutkan_terbaru_dan_menyaring_kepemilikan(): void
    {
        $nowWib = CarbonImmutable::create(2026, 11, 17, 10, 0, 0, CircularActivityService::TIMEZONE);
        $this->travelTo($nowWib);

        $warga = User::factory()->create();
        $rekan = User::factory()->create();
        $orangLain = User::factory()->create();

        $olderOrder = Order::factory()->paid($nowWib->subDays(5)->utc())->create([
            'buyer_id' => $warga->id,
            'seller_id' => $rekan->id,
        ]);
        $olderItem = OrderItem::factory()->preloved(1.00)->create([
            'order_id' => $olderOrder->id,
            'title_snapshot' => 'Sepeda Lipat Lama',
        ]);

        $newerOrder = Order::factory()->paid($nowWib->subDay()->utc())->create([
            'seller_id' => $warga->id,
            'buyer_id' => $rekan->id,
        ]);
        $newerItem = OrderItem::factory()->recyclable(5.00)->create([
            'order_id' => $newerOrder->id,
            'title_snapshot' => 'Botol PET Terpilah',
        ]);

        // Pesanan belum lunas dan pesanan orang lain tidak boleh muncul
        $unpaidOrder = Order::factory()->cancelled()->create([
            'buyer_id' => $warga->id,
            'seller_id' => $rekan->id,
        ]);
        OrderItem::factory()->create(['order_id' => $unpaidOrder->id, 'title_snapshot' => 'Item Batal']);

        $otherOrder = Order::factory()->paid($nowWib->utc())->create([
            'buyer_id' => $orangLain->id,
            'seller_id' => $rekan->id,
        ]);
        OrderItem::factory()->create(['order_id' => $otherOrder->id, 'title_snapshot' => 'Item Orang Lain']);

        $paginator = $this->service->paginateItems($warga);

        $this->assertSame(2, $paginator->total());
        $this->assertSame([$newerItem->id, $olderItem->id], $paginator->getCollection()->pluck('id')->all());

        $sellerOnly = $this->service->paginateItems($warga, CircularActivityService::PERIOD_ALL, CircularActivityService::ROLE_SELLER);
        $this->assertSame([$newerItem->id], $sellerOnly->getCollection()->pluck('id')->all());
    }
}
