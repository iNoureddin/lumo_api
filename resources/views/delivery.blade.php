@extends('staff-layout', ['portal' => 'delivery', 'isLogin' => $orders === null])

@section('title', 'Delivery')
@section('loginTitle', 'Delivery sign in')

@section('navigation')
    @if (auth()->user()?->is_manager)
        <a href="{{ route('admin.index') }}#orders">Orders</a>
    @endif
@endsection

@section('styles')
.delivery-order {
    display: grid;
    grid-template-columns: minmax(0, .8fr) minmax(0, 1.2fr) minmax(0, 1.2fr) 226px;
    overflow-wrap: anywhere;
}
.delivery-order > div { min-width: 0 }
.delivery-order h2 { font-size: 18px }
.delivery-order .items { list-style: none; margin: 0; padding: 0 }
.delivery-order li + li { margin-top: 8px }
.delivery-order address { text-align: left; unicode-bidi: plaintext }
.delivery-order .action { display: flex; gap: 8px; align-items: center; justify-content: center; padding-inline: 12px }
.delivery-order .action svg { flex: none }
@media (max-width: 950px) {
    .delivery-order { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px }
    .delivery-order .action { justify-self: start }
}
@media (max-width: 600px) {
    .delivery-order { grid-template-columns: minmax(0, 1fr); border-bottom-width: 4px }
    .delivery-order .action { justify-self: stretch }
    .delivery-order .order-meta { display: grid; grid-template-columns: 1fr auto; align-items: center }
    .order-meta .muted { grid-row: 2; grid-column: 1 / -1 }
    .delivery-order address { border-top: 1px solid var(--line); padding-top: 14px }
}
@endsection

@section('content')
@if ($orders !== null)
    <div class="toolbar">
        <h1>Orders out for delivery</h1>
        <span class="muted">{{ $orders->total() }} {{ $orders->total() === 1 ? 'active delivery' : 'active deliveries' }}</span>
    </div>
    <section class="card" aria-label="Delivery queue">
        @forelse ($orders as $order)
            <article class="order delivery-order">
                <div class="order-meta">
                    <h2>#LM-{{ $order->id }}</h2>
                    <p class="muted">{{ $order->created_at->format('d M Y, H:i') }} · <span class="price">&#36;{{ $order->total }}</span></p>
                    <strong>{{ $order->status }}</strong>
                </div>
                <ul class="items">
                    @foreach ($order->items as $orderItem)
                        @php($product = $products->get($orderItem->product_id))
                        <li>
                            <strong>{{ $orderItem->quantity }} × {{ $product?->name ?? $orderItem->product_id }}</strong>
                            <p class="muted">{{ $orderItem->color ?: $product?->color }} / {{ $orderItem->size }}</p>
                        </li>
                    @endforeach
                </ul>
                @include('delivery-address', ['showMissingMap' => true, 'mapButton' => true])
            </article>
        @empty
            <p class="order muted">No orders are out for delivery.</p>
        @endforelse
    </section>
    @if ($orders->hasPages())
        <div class="toolbar" role="navigation" aria-label="Delivery pages">
            @if ($orders->previousPageUrl())
                <a href="{{ $orders->previousPageUrl() }}">Previous</a>
            @endif
            @if ($orders->nextPageUrl())
                <a href="{{ $orders->nextPageUrl() }}">Next</a>
            @endif
        </div>
    @endif
@endif
@endsection
