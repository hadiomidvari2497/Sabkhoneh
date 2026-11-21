@extends('layouts.marketplace')
@section('title', 'ثبت درخواست ملک')
@section('content')
<section class="hero"><h1>ملک موردنظرت را درخواست کن</h1><p>مشخصات ملک دلخواهت را بنویس؛ آگهی‌دهندگان می‌توانند ملک‌های مناسب را برایت پیشنهاد بدهند.</p></section>
<form method="POST" action="{{ route('property-requests.store') }}" class="form-card" style="max-width:850px;margin:24px auto;padding:24px;background:#fff;border:1px solid var(--line,#e5e7eb);border-radius:18px">
    @csrf
    @if($errors->any())<div class="flash" role="alert">{{ $errors->first() }}</div>@endif
    <div class="fields">
        <label class="field">برای چه کاری دنبال ملک هستید؟<select name="request_type" required><option value="buy" @selected(old('request_type')==='buy')>خرید</option><option value="rent" @selected(old('request_type','rent')==='rent')>اجاره</option></select></label>
        <label class="field">نوع ملک<select name="property_type" required>@foreach(\App\Models\PropertyListing::PROPERTY_TYPES as $key=>$label)<option value="{{ $key }}" @selected(old('property_type','residential')===$key)>{{ $label }}</option>@endforeach</select></label>
        <label class="field">استان<input name="province" value="{{ old('province') }}" maxlength="100"></label>
        <label class="field">شهر<input name="city" value="{{ old('city') }}" required maxlength="100" placeholder="مثلاً تهران"></label>
        <label class="field">محله یا محدوده<input name="neighborhood" value="{{ old('neighborhood') }}" maxlength="120" placeholder="مثلاً سعادت‌آباد"></label>
        <label class="field">حداقل بودجه (تومان)<input type="number" name="min_budget" min="0" value="{{ old('min_budget') }}" inputmode="numeric"></label>
        <label class="field">حداکثر بودجه (تومان)<input type="number" name="max_budget" min="0" value="{{ old('max_budget') }}" inputmode="numeric"></label>
        <label class="field">حداقل متراژ<input type="number" name="min_area" min="1" step="0.01" value="{{ old('min_area') }}"></label>
        <label class="field">حداکثر متراژ<input type="number" name="max_area" min="1" step="0.01" value="{{ old('max_area') }}"></label>
        <label class="field">حداقل تعداد اتاق<input type="number" name="bedrooms" min="0" max="30" value="{{ old('bedrooms') }}"></label>
        <label class="field span-all">توضیحات و اولویت‌ها<textarea name="description" required minlength="15" maxlength="3000" rows="5" placeholder="مثلاً نورگیر بودن، آسانسور، پارکینگ یا نزدیکی به مترو...">{{ old('description') }}</textarea></label>
    </div>
    <p class="muted" style="margin:16px 0">درخواست شما ۳۰ روز نمایش داده می‌شود و هر زمان بتوانید آن را ببندید.</p>
    <div class="actions"><button class="btn lg" type="submit">ثبت درخواست</button><a class="btn light lg" href="{{ route('property-requests.index') }}">انصراف</a></div>
</form>
@endsection
