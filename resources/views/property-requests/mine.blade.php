@extends('layouts.marketplace')
@section('title', 'درخواست‌های ملک من')
@section('content')
<section class="hero"><h1>درخواست‌ها و پیشنهادهای من</h1><p>درخواست‌های ثبت‌شده و پیشنهادهایی را که برای متقاضیان فرستاده‌اید مدیریت کنید.</p><a class="btn" href="{{ route('property-requests.create') }}">ثبت درخواست جدید</a></section>
<div class="results-head"><h2>درخواست‌های ثبت‌شده من</h2><span>{{ \App\Support\Fa::num($requests->total()) }} مورد</span></div>
<div class="grid">
@forelse($requests as $item)
<article class="card" style="padding:18px">
    <span class="badge">{{ $item->typeLabel() }} · {{ $item->status === 'open' ? 'فعال' : 'بسته‌شده' }}</span>
    <h3>{{ \App\Models\PropertyListing::PROPERTY_TYPES[$item->property_type] ?? 'ملک' }} در {{ $item->city }}</h3>
    <p class="muted">{{ $item->neighborhood ?: 'بدون محدوده محله' }}</p>
    <strong>{{ \App\Support\Fa::num($item->offers_count) }} پیشنهاد دریافت‌شده</strong>
    <a class="btn lg" style="width:100%;margin-top:14px" href="{{ route('property-requests.show', $item) }}">مدیریت درخواست و پیشنهادها</a>
</article>
@empty<div class="empty" style="grid-column:1/-1"><h3>هنوز درخواستی ثبت نکرده‌اید</h3><a class="btn" href="{{ route('property-requests.create') }}">ثبت اولین درخواست</a></div>@endforelse
</div>
<div class="pagination">{{ $requests->links() }}</div>
<div class="results-head" style="margin-top:34px"><h2>پیشنهادهای ارسالی من</h2><span>{{ \App\Support\Fa::num($sentOffers->total()) }} مورد</span></div>
<div class="grid">
@forelse($sentOffers as $offer)
<article class="card" style="padding:18px">
    <h3>{{ $offer->listing?->title ?: 'آگهی حذف‌شده' }}</h3>
    <p>برای درخواست {{ $offer->propertyRequest?->typeLabel() }} در {{ $offer->propertyRequest?->city }}</p>
    <span class="badge">{{ ['pending'=>'در انتظار پاسخ','accepted'=>'پذیرفته‌شده','rejected'=>'ردشده'][$offer->status] ?? $offer->status }}</span>
    @if($offer->propertyRequest)<a class="btn light" style="margin-top:12px" href="{{ route('property-requests.show', $offer->propertyRequest) }}">مشاهده درخواست</a>@endif
</article>
@empty<div class="empty" style="grid-column:1/-1"><p class="muted">هنوز پیشنهادی ارسال نکرده‌اید.</p></div>@endforelse
</div>
<div class="pagination">{{ $sentOffers->links() }}</div>
@endsection
