<?php

namespace App\Services;

use App\Enums\ListingType;
use App\Models\CartItem;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Notifications\OrderCreatedNotification;
use App\Support\NotificationSender;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private readonly OrderStatusHistoryService $history,
    ) {}

    /**
     * Menampilkan preview checkout untuk satu penjual.
     */
    public function preview(User $buyer, int $sellerId): array
    {
        $cartItems = $this->getSellerCart($buyer, $sellerId);

        if ($cartItems->isEmpty()) {
            throw ValidationException::withMessages([
                'cart' => 'Keranjang untuk penjual ini kosong.',
            ]);
        }

        $items = $cartItems->map(function (CartItem $cartItem) use ($buyer) {
            $listing = $cartItem->listing;

            $this->validateListing(
                $buyer,
                $listing,
                (int) $cartItem->quantity
            );

            $unitPrice = (int) $listing->price;
            $quantity = (int) $cartItem->quantity;
            $type = $this->listingTypeValue($listing->listing_type);

            return [
                'cart_item_id' => $cartItem->id,
                'listing_id' => $listing->id,
                'title' => $listing->title,
                'type' => $type,
                'type_label' => ListingType::from($type)->label(),
                'quantity' => $quantity,
                'price_seen' => (int) $cartItem->price_seen,
                'price_changed' => (int) $cartItem->price_seen !== $unitPrice,
                'unit_price' => $unitPrice,
                'subtotal' => $unitPrice * $quantity,
            ];
        });

        return [
            'seller' => $cartItems->first()->listing->seller,
            'items' => $items,
            'total' => $items->sum('subtotal'),
            'preview_hash' => $this->generateCheckoutHash($items),
        ];
    }

    /**
     * Membuat pesanan dan mereservasi stok.
     */
    public function checkout(
        User $buyer,
        int $sellerId,
        string $checkoutKey,
        string $previewHash
    ): Order {
        $this->validateCheckoutInput($checkoutKey, $previewHash);

        $checkoutKey = trim($checkoutKey);
        $previewHash = strtolower(trim($previewHash));

        try {
            return DB::transaction(function () use (
                $buyer,
                $sellerId,
                $checkoutKey,
                $previewHash
            ) {
                $existingOrder = $this->getExistingOrderForRequest(
                    $checkoutKey,
                    $buyer,
                    $sellerId,
                    $previewHash
                );

                if ($existingOrder) {
                    return $existingOrder;
                }

                $cartItems = $this->getSellerCart(
                    $buyer,
                    $sellerId,
                    lockForUpdate: true
                );

                $this->ensureCartIsNotEmpty($cartItems);

                $preparedItems = $this->prepareCheckoutItems(
                    $buyer,
                    $sellerId,
                    $cartItems
                );

                $currentHash = $this->generateCheckoutHash($preparedItems);

                $this->ensurePreviewIsCurrent($previewHash, $currentHash);

                $order = $this->createOrder(
                    $buyer,
                    $sellerId,
                    $checkoutKey,
                    $currentHash,
                    $preparedItems
                );

                $this->saveOrderItems($order, $preparedItems);
                $this->clearPurchasedCart($buyer, $cartItems);

                $order->load(['items', 'buyer', 'seller']);

                if ($order->seller !== null) {
                    NotificationSender::send($order->seller, new OrderCreatedNotification($order));
                }

                NotificationSender::send($buyer, new OrderCreatedNotification($order));

                return $order;
            });
        } catch (QueryException $exception) {
            $existingOrder = $this->getExistingOrderForRequest(
                $checkoutKey,
                $buyer,
                $sellerId,
                $previewHash
            );

            if ($existingOrder) {
                return $existingOrder;
            }

            throw $exception;
        }
    }

    /**
     * Memvalidasi input checkout sebelum transaksi.
     */
    private function validateCheckoutInput(
        string $checkoutKey,
        string $previewHash
    ): void {
        if (trim($checkoutKey) === '' || strlen(trim($checkoutKey)) > 100) {
            throw ValidationException::withMessages([
                'checkout_key' => 'Kunci checkout tidak valid.',
            ]);
        }

        if (! preg_match('/\A[a-f0-9]{64}\z/i', trim($previewHash))) {
            throw ValidationException::withMessages([
                'preview_hash' => 'Data preview checkout tidak valid. Silakan muat ulang halaman.',
            ]);
        }
    }

    /**
     * Mengambil order berdasarkan checkout key.
     */
    private function findExistingOrder(string $checkoutKey): ?Order
    {
        return Order::query()
            ->where('checkout_key', $checkoutKey)
            ->first();
    }

    /**
     * Memastikan checkout key tidak digunakan untuk permintaan berbeda.
     */
    private function getExistingOrderForRequest(
        string $checkoutKey,
        User $buyer,
        int $sellerId,
        string $previewHash
    ): ?Order {
        $existingOrder = $this->findExistingOrder($checkoutKey);

        if (! $existingOrder) {
            return null;
        }

        $this->ensureSameCheckoutRequest(
            $existingOrder,
            $buyer,
            $sellerId,
            $previewHash
        );

        return $existingOrder->load('items');
    }

    /**
     * Memastikan keranjang memiliki barang untuk diproses.
     */
    private function ensureCartIsNotEmpty(Collection $cartItems): void
    {
        if ($cartItems->isEmpty()) {
            throw ValidationException::withMessages([
                'cart' => 'Keranjang untuk penjual ini kosong.',
            ]);
        }
    }

    /**
     * Menyiapkan dan memvalidasi seluruh item checkout.
     */
    private function prepareCheckoutItems(
        User $buyer,
        int $sellerId,
        Collection $cartItems
    ): Collection {
        return $cartItems->map(function (CartItem $cartItem) use (
            $buyer,
            $sellerId
        ) {
            return $this->prepareCheckoutItem(
                $buyer,
                $sellerId,
                $cartItem
            );
        });
    }

    /**
     * Mengunci listing dan menyiapkan satu item checkout.
     */
    private function prepareCheckoutItem(
        User $buyer,
        int $sellerId,
        CartItem $cartItem
    ): array {
        $listing = Listing::query()
            ->whereKey($cartItem->listing_id)
            ->lockForUpdate()
            ->with(['seller', 'hub'])
            ->first();

        if (! $listing) {
            throw ValidationException::withMessages([
                'cart' => 'Salah satu barang sudah tidak tersedia.',
            ]);
        }

        if ((int) $listing->user_id !== $sellerId) {
            throw ValidationException::withMessages([
                'cart' => 'Barang tidak sesuai dengan penjual yang dipilih.',
            ]);
        }

        $quantity = (int) $cartItem->quantity;

        $this->validateListing($buyer, $listing, $quantity);

        $unitPrice = (int) $listing->price;

        return [
            'cart_item' => $cartItem,
            'listing' => $listing,
            'listing_id' => (int) $listing->id,
            'title' => $listing->title,
            'type' => $this->listingTypeValue($listing->listing_type),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'subtotal' => $unitPrice * $quantity,
        ];
    }

    /**
     * Memastikan data checkout belum berubah sejak preview.
     */
    private function ensurePreviewIsCurrent(
        string $previewHash,
        string $currentHash
    ): void {
        if (! hash_equals($previewHash, $currentHash)) {
            throw ValidationException::withMessages([
                'checkout' => 'Harga atau isi keranjang berubah. Silakan periksa kembali checkout sebelum melanjutkan.',
            ]);
        }
    }

    /**
     * Membuat order dan mencatat status awal.
     */
    private function createOrder(
        User $buyer,
        int $sellerId,
        string $checkoutKey,
        string $currentHash,
        Collection $preparedItems
    ): Order {
        $order = Order::query()->create([
            'checkout_key' => $checkoutKey,
            'checkout_hash' => $currentHash,
            'order_number' => 'SRK-'.strtoupper(bin2hex(random_bytes(8))),
            'buyer_id' => $buyer->id,
            'seller_id' => $sellerId,
            'total' => $preparedItems->sum('subtotal'),
            'status' => Order::STATUS_PENDING_PAYMENT,
            'expires_at' => now()->addHours(24),
        ]);

        $this->history->record(
            $order,
            null,
            Order::STATUS_PENDING_PAYMENT,
            'Pesanan dibuat dan menunggu pembayaran.'
        );

        return $order;
    }

    /**
     * Menyimpan item order dan mengurangi stok listing.
     */
    private function saveOrderItems(
        Order $order,
        Collection $preparedItems
    ): void {
        foreach ($preparedItems as $item) {
            /** @var Listing $listing */
            $listing = $item['listing'];

            /** @var CartItem $cartItem */
            $cartItem = $item['cart_item'];

            $cartItem->update([
                'price_seen' => $item['unit_price'],
            ]);

            OrderItem::query()->create([
                'order_id' => $order->id,
                'listing_id' => $listing->id,
                'title_snapshot' => $item['title'],
                'type_snapshot' => $item['type'],
                'unit_price' => $item['unit_price'],
                'weight_per_unit_snapshot' => $listing->weight_per_lot_kg,
                'quantity' => $item['quantity'],
                'subtotal' => $item['subtotal'],
            ]);

            $listing->decrement('stock', $item['quantity']);
        }
    }

    /**
     * Menghapus item keranjang yang sudah berhasil di-checkout.
     */
    private function clearPurchasedCart(
        User $buyer,
        Collection $cartItems
    ): void {
        CartItem::query()
            ->where('user_id', $buyer->id)
            ->whereIn('id', $cartItems->pluck('id'))
            ->delete();
    }

    private function ensureSameCheckoutRequest(
        Order $existingOrder,
        User $buyer,
        int $sellerId,
        string $previewHash
    ): void {
        if (
            (int) $existingOrder->buyer_id !== (int) $buyer->id
            || (int) $existingOrder->seller_id !== $sellerId
            || ! is_string($existingOrder->checkout_hash)
            || ! hash_equals($existingOrder->checkout_hash, $previewHash)
        ) {
            throw ValidationException::withMessages([
                'checkout' => 'Kunci checkout sudah digunakan.',
            ]);
        }
    }

    private function generateCheckoutHash(Collection $items): string
    {
        $fingerprintItems = $items
            ->map(function (array $item) {
                return [
                    'listing_id' => (int) $item['listing_id'],
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => (int) $item['unit_price'],
                ];
            })
            ->sortBy('listing_id')
            ->values();

        $fingerprint = $fingerprintItems
            ->map(fn (array $item) => implode(':', [
                $item['listing_id'],
                $item['quantity'],
                $item['unit_price'],
            ]))
            ->implode('|');

        return hash('sha256', $fingerprint);
    }

    private function getSellerCart(
        User $buyer,
        int $sellerId,
        bool $lockForUpdate = false
    ): Collection {
        $query = $buyer->cartItems()
            ->whereHas('listing', function ($query) use ($sellerId) {
                $query->where('user_id', $sellerId);
            })
            ->with(['listing.seller', 'listing.hub'])
            ->orderBy('listing_id')
            ->orderBy('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    private function validateListing(
        User $buyer,
        Listing $listing,
        int $quantity
    ): void {
        if ((int) $listing->user_id === (int) $buyer->id) {
            throw ValidationException::withMessages([
                'cart' => 'Kamu tidak bisa membeli barang milik sendiri.',
            ]);
        }

        if (! $listing->isPurchasable()) {
            throw ValidationException::withMessages([
                'cart' => "Barang {$listing->title} sudah tidak tersedia.",
            ]);
        }

        if ($quantity < 1 || $quantity > (int) $listing->stock) {
            throw ValidationException::withMessages([
                'cart' => "Stok barang {$listing->title} tidak mencukupi.",
            ]);
        }
    }

    private function listingTypeValue(mixed $type): string
    {
        if ($type instanceof ListingType) {
            return $type->value;
        }

        $value = (string) $type;

        if (! in_array(
            $value,
            array_column(ListingType::cases(), 'value'),
            true
        )) {
            throw ValidationException::withMessages([
                'cart' => 'Jenis barang tidak valid.',
            ]);
        }

        return $value;
    }
}
