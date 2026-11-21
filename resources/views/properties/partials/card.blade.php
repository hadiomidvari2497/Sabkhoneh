@php
    $cardPhotos = $listing->photoUrls();
    $cardBadge = in_array($listing->listing_type, ['rent', 'rent_request'], true) ? 'is-rent' : 'is-sale'; // همرنگ نشانگر نقشه
    $cardFa = \App\Support\Fa::class;
    $cardPriority = isset($loop) && $loop->depth === 1 && $loop->index < 3; // سه کارت اول بالای صفحه: بدون lazy
    $cardDays = $listing->created_at ? (int) floor(abs($listing->created_at->diffInDays(now()))) : null;
    $cardAgo = match (true) {
        $cardDays === null => null,
        $cardDays <= 0 => 'امروز',
        $cardDays === 1 => 'دیروز',
        $cardDays < 30 => $cardFa::num($cardDays).' روز پیش',
        $cardDays < 365 => $cardFa::num(intdiv($cardDays, 30)).' ماه پیش',
        default => $cardFa::num(intdiv($cardDays, 365)).' سال پیش',
    };
@endphp
<div class="market-card-wrap" data-favorite-card>
<a class="card {{ $cardBadge }}" href="{{ route('properties.show', $listing) }}">
    <div class="photo @if($cardPhotos) has-img @endif">
        <span class="badge {{ $cardBadge }}">{{ $listing->listingTypeLabel() }}</span>
        @if($listing->featured_until && $listing->featured_until->isFuture())
            <span class="badge featured">ویژه</span>
        @endif
        @if($cardPhotos)
            <img src="{{ $cardPhotos[0] }}" alt="{{ $listing->title }}" width="640" height="512" @if($cardPriority) fetchpriority="high" @else loading="lazy" @endif decoding="async">
            @if(count($cardPhotos) > 1)<span class="count"><svg class="icon" aria-hidden="true"><use href="#i-image"/></svg>{{ $cardFa::num(count($cardPhotos)) }}</span>@endif
        @else
            <svg class="icon" aria-hidden="true"><use href="#i-image"/></svg>
        @endif
    </div>
    <div class="body">
        <h3>{{ $listing->title }}</h3>
        <div class="loc"><span><svg class="icon" aria-hidden="true"><use href="#i-pin"/></svg>{{ $listing->city }}@if($listing->neighborhood)، {{ $listing->neighborhood }}@endif</span>@if($cardAgo)<span class="ago">{{ $cardAgo }}</span>@endif</div>
        @if($listing->area || $listing->bedrooms !== null || $listing->floor !== null)
        <div class="specs">
            @if($listing->area)<span><svg class="icon" aria-hidden="true"><use href="#i-area"/></svg>{{ $cardFa::num((float) $listing->area) }} متر</span>@endif
            @if($listing->bedrooms !== null)<span><svg class="icon" aria-hidden="true"><use href="#i-bed"/></svg>{{ $cardFa::num($listing->bedrooms) }} خواب</span>@endif
            @if($listing->floor !== null)<span><svg class="icon" aria-hidden="true"><use href="#i-floor"/></svg>طبقه {{ $cardFa::num($listing->floor) }}</span>@endif
        </div>
        @endif
        <div class="price">
            @foreach($listing->priceRows(true) as $row)
                <div>@if($row['label'])<small>{{ $row['label'] }}</small>@endif<span>{{ $row['value'] }}</span></div>
            @endforeach
        </div>
    </div>
</a>
@auth
<form class="market-save-form" method="POST" action="{{ route('properties.favorites.toggle', $listing) }}" data-favorite-form>@csrf
<button class="market-save-btn @if((bool) ($listing->is_favorited ?? false)) is-saved @endif" type="submit" aria-label="{{ (bool) ($listing->is_favorited ?? false) ? 'حذف از نشان‌شده‌ها' : 'نشان کردن آگهی' }}" title="{{ (bool) ($listing->is_favorited ?? false) ? 'نشان‌شده' : 'نشان کردن' }}"><svg class="icon" aria-hidden="true"><use href="#i-bookmark"/></svg></button>
</form>
@endauth
</div>
