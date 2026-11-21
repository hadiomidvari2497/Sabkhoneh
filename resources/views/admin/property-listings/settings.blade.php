@extends('admin.layout')
@section('title', 'تنظیمات بازارچه آگهی')
@section('content')
@php
    $packages = old('packages', $packages);
    $subscriptionPlans = old('subscription_plans', $subscriptionPlans);
@endphp
<div class="card">
    <div class="page-h">
        <h2>تنظیمات بازارچه آگهی‌های ملکی</h2>
        <span class="pill">مدیریت سهمیه و بسته‌ها</span>
    </div>
    <p style="color:var(--muted);font-size:13px;line-height:1.8">
        سهمیه بر اساس حساب کاربری محاسبه می‌شود و به نقش کاربر در ساختمان ارتباطی ندارد.
        آگهی‌های غیرفعال و بسته‌شده در سهمیه آگهی فعال محاسبه نمی‌شوند.
    </p>
    <form method="POST" action="{{ route('admin.property-listings.settings.update') }}">
        @csrf
        @method('PUT')
        <div class="fgrid">
            <div class="fld">
                <label for="free_limit">تعداد آگهی فعال رایگان</label>
                <input id="free_limit" name="free_limit" type="number" min="0" max="100" value="{{ old('free_limit', $freeLimit) }}" required>
                <small style="color:var(--muted)">عدد صفر یعنی ثبت آگهی رایگان غیرفعال است.</small>
                @error('free_limit')<div class="e">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="duration_days">مدت اعتبار هر آگهی (روز)</label>
                <input id="duration_days" name="duration_days" type="number" min="1" max="365" value="{{ old('duration_days', $durationDays) }}" required>
                <small style="color:var(--muted)">پس از پایان این مدت، آگهی از بازارچه خارج می‌شود. تمدید با یک اعتبار انجام می‌شود.</small>
                @error('duration_days')<div class="e">{{ $message }}</div>@enderror
            </div>
        </div>

        <h3 style="margin:26px 0 12px">تنظیمات آگهی ویژه و نردبان</h3>
        <p style="color:var(--muted);font-size:12px;line-height:1.8">هزینه این امکانات از اعتبار خریداری‌شده آگهی کسر می‌شود؛ تنظیمات زیر برای همه آگهی‌دهندگان اعمال می‌شود.</p>
        <div class="fgrid">
            <div class="fld">
                <label for="featured_days">مدت ویژه بودن آگهی (روز)</label>
                <input id="featured_days" name="featured_days" type="number" min="1" max="90" value="{{ old('featured_days', $featuredDays) }}" required>
                @error('featured_days')<div class="e">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="featured_credit_cost">هزینه ویژه‌سازی (اعتبار)</label>
                <input id="featured_credit_cost" name="featured_credit_cost" type="number" min="1" max="1000" value="{{ old('featured_credit_cost', $featuredCreditCost) }}" required>
                @error('featured_credit_cost')<div class="e">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="bump_credit_cost">هزینه هر نردبان (اعتبار)</label>
                <input id="bump_credit_cost" name="bump_credit_cost" type="number" min="1" max="1000" value="{{ old('bump_credit_cost', $bumpCreditCost) }}" required>
                @error('bump_credit_cost')<div class="e">{{ $message }}</div>@enderror
            </div>
            <div class="fld">
                <label for="bump_cooldown_hours">فاصله مجاز بین نردبان‌ها (ساعت)</label>
                <input id="bump_cooldown_hours" name="bump_cooldown_hours" type="number" min="1" max="720" value="{{ old('bump_cooldown_hours', $bumpCooldownHours) }}" required>
                @error('bump_cooldown_hours')<div class="e">{{ $message }}</div>@enderror
            </div>
        </div>

        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin:24px 0 12px">
            <h3 style="margin:0">بسته‌های آگهی اضافی</h3>
            <button class="btn sec sm" type="button" id="add-package">افزودن بسته</button>
        </div>
        <div id="packages" class="fgrid">
            @foreach($packages as $index => $package)
                <div class="fld" style="border:1px solid var(--border);border-radius:12px;padding:14px;position:relative">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                        <b>بسته آگهی</b>
                        <button type="button" class="btn dng sm remove-package">حذف</button>
                    </div>
                    <label>تعداد آگهی</label>
                    <input type="number" name="packages[{{ $index }}][quantity]" min="1" max="1000" value="{{ $package['quantity'] }}" required>
                    <label style="margin-top:10px">قیمت (تومان)</label>
                    <input type="number" name="packages[{{ $index }}][price]" min="0" max="1000000000" value="{{ $package['price'] }}" required>
                    <label style="display:flex;gap:8px;align-items:center;margin-top:12px">
                        <input type="checkbox" name="packages[{{ $index }}][active]" value="1" style="width:auto" @checked($package['active'] ?? false)>
                        فعال و قابل خرید
                    </label>
                </div>
            @endforeach
        </div>
        @error('packages')<div class="e">{{ $message }}</div>@enderror
        @error('packages.*.quantity')<div class="e">{{ $message }}</div>@enderror
        @error('packages.*.price')<div class="e">{{ $message }}</div>@enderror

        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin:28px 0 12px">
            <h3 style="margin:0">پلن‌های اشتراک ویژه بازار املاک</h3>
            <button class="btn sec sm" type="button" id="add-subscription-plan">افزودن پلن اشتراک</button>
        </div>
        <p style="color:var(--muted);font-size:12px;line-height:1.8">اشتراک ویژه فقط برای بازار املاک است و به اشتراک ساختمان‌ها ارتباطی ندارد. دارنده اشتراک می‌تواند بدون مصرف اعتبار آگهی ثبت و تمدید کند؛ نردبان و ویژه‌سازی همچنان اعتبار مصرف می‌کنند. برای فعال‌سازی هر پلن، مبلغ و گزینه فعال را تنظیم کنید.</p>
        <div id="subscription-plans" class="fgrid">
            @foreach($subscriptionPlans as $index => $plan)
                <div class="fld subscription-plan-card" style="border:1px solid var(--border);border-radius:12px;padding:14px">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px"><b>پلن اشتراک</b><button type="button" class="btn dng sm remove-subscription-plan">حذف</button></div>
                    <label>شناسه انگلیسی یکتا</label><input name="subscription_plans[{{ $index }}][key]" value="{{ $plan['key'] }}" pattern="[A-Za-z0-9_-]+" maxlength="80" required>
                    <label style="margin-top:8px">نام پلن</label><input name="subscription_plans[{{ $index }}][name]" value="{{ $plan['name'] }}" maxlength="120" required>
                    <div class="fgrid" style="grid-template-columns:1fr 1fr;gap:8px">
                        <div><label>مدت (روز)</label><input type="number" name="subscription_plans[{{ $index }}][duration_days]" min="1" max="3650" value="{{ $plan['duration_days'] }}" required></div>
                        <div><label>قیمت (تومان)</label><input type="number" name="subscription_plans[{{ $index }}][price]" min="0" max="1000000000" value="{{ $plan['price'] }}" required></div>
                    </div>
                    <label style="margin-top:8px">توضیح کوتاه</label><input name="subscription_plans[{{ $index }}][description]" value="{{ $plan['description'] ?? '' }}" maxlength="500">
                    <label style="display:flex;gap:8px;align-items:center;margin-top:12px"><input type="checkbox" name="subscription_plans[{{ $index }}][active]" value="1" style="width:auto" @checked($plan['active'] ?? false)>فعال و قابل خرید</label>
                </div>
            @endforeach
        </div>
        @error('subscription_plans')<div class="e">{{ $message }}</div>@enderror
        @error('subscription_plans.*.key')<div class="e">{{ $message }}</div>@enderror
        @error('subscription_plans.*.name')<div class="e">{{ $message }}</div>@enderror
        @error('subscription_plans.*.duration_days')<div class="e">{{ $message }}</div>@enderror
        @error('subscription_plans.*.price')<div class="e">{{ $message }}</div>@enderror

        <div class="fbar" style="margin-top:20px">
            <button class="btn" type="submit">ذخیره تنظیمات</button>
        </div>
    </form>
</div>
<script>
(() => {
    const container = document.getElementById('packages');
    const add = document.getElementById('add-package');
    if (!container || !add) return;
    const reindex = () => [...container.children].forEach((card, index) => {
        card.querySelectorAll('input').forEach(input => {
            input.name = input.name.replace(/packages\\[\\d+\\]/, 'packages[' + index + ']');
        });
    });
    container.addEventListener('click', event => {
        if (event.target.closest('.remove-package')) {
            event.target.closest('.fld').remove();
            reindex();
        }
    });
    add.addEventListener('click', () => {
        const index = container.children.length;
        const card = document.createElement('div');
        card.className = 'fld';
        card.style.cssText = 'border:1px solid var(--border);border-radius:12px;padding:14px;position:relative';
        card.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px"><b>بسته آگهی</b><button type="button" class="btn dng sm remove-package">حذف</button></div><label>تعداد آگهی</label><input type="number" name="packages['+index+'][quantity]" min="1" max="1000" value="1" required><label style="margin-top:10px">قیمت (تومان)</label><input type="number" name="packages['+index+'][price]" min="0" max="1000000000" value="0" required><label style="display:flex;gap:8px;align-items:center;margin-top:12px"><input type="checkbox" name="packages['+index+'][active]" value="1" checked style="width:auto">فعال و قابل خرید</label>';
        container.appendChild(card);
    });

    const planContainer = document.getElementById('subscription-plans');
    const addPlan = document.getElementById('add-subscription-plan');
    if (planContainer && addPlan) {
        const reindexPlans = () => [...planContainer.children].forEach((card, index) => {
            card.querySelectorAll('input').forEach(input => {
                input.name = input.name.replace(/subscription_plans\[\d+\]/, 'subscription_plans[' + index + ']');
            });
        });
        planContainer.addEventListener('click', event => {
            if (event.target.closest('.remove-subscription-plan')) {
                event.target.closest('.subscription-plan-card').remove();
                reindexPlans();
            }
        });
        addPlan.addEventListener('click', () => {
            const index = planContainer.children.length;
            const card = document.createElement('div');
            card.className = 'fld subscription-plan-card';
            card.style.cssText = 'border:1px solid var(--border);border-radius:12px;padding:14px';
            card.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px"><b>پلن اشتراک</b><button type="button" class="btn dng sm remove-subscription-plan">حذف</button></div><label>شناسه انگلیسی یکتا</label><input name="subscription_plans['+index+'][key]" value="plan-'+(index+1)+'" pattern="[A-Za-z0-9_-]+" maxlength="80" required><label style="margin-top:8px">نام پلن</label><input name="subscription_plans['+index+'][name]" value="" maxlength="120" required><div class="fgrid" style="grid-template-columns:1fr 1fr;gap:8px"><div><label>مدت (روز)</label><input type="number" name="subscription_plans['+index+'][duration_days]" min="1" max="3650" value="30" required></div><div><label>قیمت (تومان)</label><input type="number" name="subscription_plans['+index+'][price]" min="0" max="1000000000" value="0" required></div></div><label style="margin-top:8px">توضیح کوتاه</label><input name="subscription_plans['+index+'][description]" maxlength="500"><label style="display:flex;gap:8px;align-items:center;margin-top:12px"><input type="checkbox" name="subscription_plans['+index+'][active]" value="1" checked style="width:auto">فعال و قابل خرید</label>';
            planContainer.appendChild(card);
        });
    }
})();
</script>
@endsection
