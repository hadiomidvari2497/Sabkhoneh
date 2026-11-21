@extends('layouts.marketplace')
@section('title', 'درخواست '. $propertyRequest->typeLabel().' ملک در '.$propertyRequest->city)
@section('content')
<div style="max-width:900px;margin:24px auto">
    <a href="{{ route('property-requests.index') }}" class="muted">← بازگشت به درخواست‌ها</a>
    <article class="card" style="padding:24px;margin-top:14px">
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap"><span class="badge">درخواست {{ $propertyRequest->typeLabel() }}</span><small class="muted">ثبت {{ $propertyRequest->created_at?->diffForHumans() }}</small></div>
        <h1>{{ \App\Models\PropertyListing::PROPERTY_TYPES[$propertyRequest->property_type] ?? 'ملک' }} برای {{ $propertyRequest->typeLabel() }} در {{ $propertyRequest->city }}</h1>
        <p class="muted">{{ $propertyRequest->province ? $propertyRequest->province.' · ' : '' }}{{ $propertyRequest->neighborhood ?: 'محدوده دلخواه' }}</p>
        <div class="specs" style="display:flex;gap:16px;flex-wrap:wrap;margin:18px 0">
            <span>بودجه: {{ $propertyRequest->min_budget ? \App\Support\Fa::short($propertyRequest->min_budget) : '—' }} تا {{ $propertyRequest->max_budget ? \App\Support\Fa::short($propertyRequest->max_budget) : 'توافقی' }} تومان</span>
            <span>متراژ: {{ $propertyRequest->min_area ? \App\Support\Fa::num($propertyRequest->min_area) : '—' }} تا {{ $propertyRequest->max_area ? \App\Support\Fa::num($propertyRequest->max_area) : '—' }} متر</span>
            @if($propertyRequest->bedrooms !== null)<span>{{ \App\Support\Fa::num($propertyRequest->bedrooms) }} خواب به بالا</span>@endif
        </div>
        <h3>توضیحات متقاضی</h3><p style="white-space:pre-line;line-height:2">{{ $propertyRequest->description }}</p>
        <p class="muted">درخواست‌دهنده: {{ $propertyRequest->user?->display_name ?: 'کاربر صابخونه' }}</p>
        @if(auth()->id() === $propertyRequest->user_id)
            <form method="POST" action="{{ route('property-requests.close', $propertyRequest) }}">@csrf @method('PATCH')<button class="btn light" type="submit">بستن درخواست</button></form>
        @endif
    </article>

    @auth
    @if(auth()->id() !== $propertyRequest->user_id && $propertyRequest->status === 'open')
    <section class="card" style="padding:24px;margin-top:18px">
        <h2>پیشنهاد ملک به متقاضی</h2>
        @if($myListings->isEmpty())
            <p class="muted">برای ارسال پیشنهاد، ابتدا یک آگهی فعال {{ $propertyRequest->request_type === 'rent' ? 'اجاره' : 'فروش' }} ثبت کنید.</p>
            <a class="btn" href="{{ route('properties.create') }}">ثبت آگهی</a>
        @else
            <form method="POST" action="{{ route('property-requests.offers.store', $propertyRequest) }}">@csrf
                <label class="field">آگهی موردنظر<select name="property_listing_id" required><option value="">انتخاب آگهی</option>@foreach($myListings as $listing)<option value="{{ $listing->id }}">{{ $listing->title }} · {{ $listing->city }}</option>@endforeach</select></label>
                <label class="field" style="display:block;margin-top:14px">پیام به متقاضی<textarea name="message" rows="4" minlength="10" maxlength="1500" required placeholder="توضیح دهید چرا این ملک با درخواست متقاضی هماهنگ است..."></textarea></label>
                <button class="btn lg" style="margin-top:14px" type="submit">ارسال پیشنهاد</button>
            </form>
        @endif
    </section>
    @endif
    @endauth

    @if(auth()->id() === $propertyRequest->user_id)
    <section class="card" style="padding:24px;margin-top:18px">
        <h2>پیشنهادهای دریافت‌شده ({{ $propertyRequest->offers->count() }})</h2>
        @forelse($propertyRequest->offers as $offer)
            <article style="padding:16px 0;border-bottom:1px solid var(--line,#e5e7eb)">
                <h3><a href="{{ route('properties.show', $offer->listing) }}">{{ $offer->listing?->title ?: 'آگهی حذف‌شده' }}</a></h3>
                <p class="muted">از طرف {{ $offer->user?->display_name ?: 'آگهی‌دهنده' }}</p>
                <p style="white-space:pre-line">{{ $offer->message }}</p>
                <span class="badge">{{ ['pending'=>'در انتظار بررسی','accepted'=>'پذیرفته‌شده','rejected'=>'ردشده'][$offer->status] ?? $offer->status }}</span>
                @if($offer->status === 'pending')
                    <div class="actions" style="margin-top:12px">
                        <form method="POST" action="{{ route('property-requests.offers.update', [$propertyRequest, $offer]) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="accepted"><button class="btn" type="submit">انتخاب این پیشنهاد</button></form>
                        <form method="POST" action="{{ route('property-requests.offers.update', [$propertyRequest, $offer]) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="rejected"><button class="btn light" type="submit">رد پیشنهاد</button></form>
                    </div>
                @endif
            </article>
        @empty
            <p class="muted">هنوز پیشنهادی دریافت نکرده‌اید. با دریافت پیشنهاد، همین‌جا نمایش داده می‌شود.</p>
        @endforelse
    </section>
    @endif
</div>
@endsection
