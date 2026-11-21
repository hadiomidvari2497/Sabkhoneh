@extends('layouts.marketplace')
@section('title', 'درخواست‌های خرید و اجاره ملک')
@section('meta_description', 'درخواست‌های واقعی خرید و اجاره ملک را ببینید و آگهی مناسب خود را به متقاضیان پیشنهاد دهید.')
@section('content')
<section class="hero">
    <h1>متقاضیان دنبال ملک شما هستند</h1>
    <p>درخواست‌های خرید و اجاره را ببینید و اگر آگهی مناسبی دارید، مستقیم به متقاضی پیشنهاد بدهید.</p>
    <div class="actions" style="justify-content:center">
        @auth<a class="btn lg" href="{{ route('property-requests.create') }}">ثبت درخواست ملک</a>@else<a class="btn lg" href="{{ route('login', ['from' => 'market']) }}">برای ثبت درخواست وارد شوید</a>@endauth
        <a class="btn light lg" href="{{ route('properties.index') }}">مشاهده آگهی‌ها</a>
    </div>
</section>
<form class="search-body" method="GET" action="{{ route('property-requests.index') }}" style="margin:20px 0;padding:18px;border:1px solid var(--line,#e5e7eb);border-radius:16px;background:#fff">
    <div class="fields">
        <label class="field">نوع درخواست<select name="request_type"><option value="">همه</option><option value="buy" @selected(request('request_type')==='buy')>خرید</option><option value="rent" @selected(request('request_type')==='rent')>اجاره</option></select></label>
        <label class="field">نوع ملک<select name="property_type"><option value="">همه</option>@foreach(\App\Models\PropertyListing::PROPERTY_TYPES as $key=>$label)<option value="{{ $key }}" @selected(request('property_type')===$key)>{{ $label }}</option>@endforeach</select></label>
        <label class="field">شهر<input name="city" value="{{ request('city') }}" placeholder="مثلاً تهران"></label>
        <label class="field">محله<input name="neighborhood" value="{{ request('neighborhood') }}" placeholder="مثلاً ونک"></label>
    </div>
    <div class="actions"><button class="btn" type="submit">جستجوی درخواست‌ها</button><a class="btn light" href="{{ route('property-requests.index') }}">پاک‌کردن</a></div>
</form>
<div class="results-head"><h2>درخواست‌های فعال</h2><span>{{ \App\Support\Fa::num($requests->total()) }} درخواست</span></div>
<div class="grid">
@forelse($requests as $item)
<article class="card" style="padding:20px">
    <div style="display:flex;justify-content:space-between;gap:12px;align-items:center"><span class="badge">{{ $item->typeLabel() }}</span><small class="muted">{{ $item->created_at?->diffForHumans() }}</small></div>
    <h3 style="margin:14px 0 8px">{{ \App\Models\PropertyListing::PROPERTY_TYPES[$item->property_type] ?? 'ملک' }} {{ $item->typeLabel() }} در {{ $item->city }}</h3>
    <p class="muted">{{ $item->province ? $item->province.' · ' : '' }}{{ $item->neighborhood ?: 'محله دلخواه' }}</p>
    <div class="specs" style="display:flex;flex-wrap:wrap;gap:12px;margin:14px 0">
        @if($item->min_area || $item->max_area)<span>{{ $item->min_area ? \App\Support\Fa::num($item->min_area) : '—' }} تا {{ $item->max_area ? \App\Support\Fa::num($item->max_area) : '—' }} متر</span>@endif
        @if($item->bedrooms !== null)<span>{{ \App\Support\Fa::num($item->bedrooms) }} خواب</span>@endif
    </div>
    <strong>{{ $item->max_budget ? 'بودجه تا '.\App\Support\Fa::short($item->max_budget).' تومان' : ($item->min_budget ? 'بودجه از '.\App\Support\Fa::short($item->min_budget).' تومان' : 'بودجه توافقی') }}</strong>
    <p class="muted" style="margin:12px 0">{{ \Illuminate\Support\Str::limit($item->description, 130) }}</p>
    <a class="btn lg" style="width:100%" href="{{ route('property-requests.show', $item) }}">مشاهده درخواست و ارسال پیشنهاد</a>
</article>
@empty
<div class="empty" style="grid-column:1/-1"><h3>هنوز درخواست فعالی ثبت نشده</h3><p class="muted">اولین درخواست را ثبت کنید تا آگهی‌دهندگان بتوانند پیشنهاد بدهند.</p>@auth<a class="btn" href="{{ route('property-requests.create') }}">ثبت درخواست ملک</a>@endauth</div>
@endforelse
</div>
<div class="pagination">{{ $requests->links() }}</div>
@endsection
