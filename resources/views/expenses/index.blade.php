@php $F = \App\Support\Fa::class; $monthName = \App\Support\Fa::MONTHS[$month - 1]; @endphp
@extends('layouts.app')
@section('title', 'هزینه‌های ماهانه')
@section('content')
<div class="card">
  <div class="page-h">
    <h2>هزینه‌های {{ $monthName }} {{ $F::digits($year) }}</h2>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <a class="btn sec sm" href="{{ route('expenses.index', ['year' => $prev[0], 'month' => $prev[1]]) }}">‹ ماه قبل</a>
      <a class="btn sec sm" href="{{ route('expenses.index', ['year' => $next[0], 'month' => $next[1]]) }}">ماه بعد ›</a>
      @if($period)<a class="btn sm" href="{{ route('charges.show', $period->id) }}">رفتن به محاسبه‌ی شارژ</a>@endif
    </div>
  </div>
  @if($locked)<div class="warnbox" style="margin:10px 0">شارژ این ماه منتشر شده است و هزینه‌ها قابل تغییر نیست.</div>@endif
  @if($period?->status?->value === 'calculated')<div class="warnbox" style="margin:10px 0">این ماه محاسبه شده است؛ با تغییر هزینه‌ها باید شارژ را دوباره محاسبه کنید.</div>@endif

  @if($expenses->isEmpty())<div class="empty">برای این ماه هزینه‌ای ثبت نشده است.</div>
  @else
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>عنوان</th><th>دسته</th><th>محدوده تقسیم</th><th>مبلغ</th><th></th></tr></thead>
    <tbody>
    @foreach($expenses as $e)
      <tr><td><b>{{ $e->title }}</b></td><td>{{ $e->category?->name ?? '—' }}</td><td>{{ match($e->target_type ?? 'all') { 'floors' => 'فقط طبقات: '.implode('، ', $e->floor_numbers ?? []), 'exclude_floors' => 'همه به‌جز طبقات: '.implode('، ', $e->floor_numbers ?? []), 'units' => 'فقط: '.$units->whereIn('id', $e->unit_ids ?? [])->map(fn ($unit) => 'واحد '.$unit->number)->implode('، '), 'exclude_units' => 'همه به‌جز: '.$units->whereIn('id', $e->unit_ids ?? [])->map(fn ($unit) => 'واحد '.$unit->number)->implode('، '), default => 'همه واحدها' } }}</td><td>{{ $F::money($e->amount) }}</td>
        <td class="act">@unless($locked)<form method="POST" action="{{ route('expenses.destroy', $e->id) }}" data-confirm="این هزینه حذف شود؟" data-confirm-title="حذف هزینه" data-confirm-icon="warning">@csrf @method('DELETE')<button class="btn dng sm" type="submit">حذف</button></form>@endunless</td></tr>
    @endforeach
    <tr><td colspan="3"><b>جمع هزینه‌ها</b></td><td colspan="2"><b>{{ $F::money($total) }}</b></td></tr>
    </tbody>
  </table></div>
  @endif
</div>

@unless($locked)
<div class="card">
  <div class="page-h"><h2>ثبت هزینه‌ی جدید</h2></div>
  <form method="POST" action="{{ route('expenses.store') }}" style="margin-top:10px">@csrf
    <input type="hidden" name="year" value="{{ $year }}"><input type="hidden" name="month" value="{{ $month }}">
    <div class="fgrid">
      <div class="fld"><label for="category_id">دسته</label>
        <select id="category_id" name="category_id"><option value="">بدون دسته (تقسیم مساوی)</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) old('category_id') === $c->id)>{{ $c->name }}</option>@endforeach</select>@error('category_id')<div class="e">{{ $message }}</div>@enderror</div>
      <div class="fld"><label for="title">عنوان *</label><input id="title" name="title" value="{{ old('title') }}" placeholder="مثلاً قبض آب مهر" required>@error('title')<div class="e">{{ $message }}</div>@enderror</div>
      <div class="fld"><label for="amount">مبلغ (تومان) *</label><input id="amount" name="amount" inputmode="numeric" value="{{ old('amount') }}" required>@error('amount')<div class="e">{{ $message }}</div>@enderror</div>
    </div>
    <div class="fld" style="margin-top:14px">
      <label for="target_type">هزینه بین کدام واحدها تقسیم شود؟</label>
      <select id="target_type" name="target_type" required>
        <option value="all" @selected(old('target_type', 'all') === 'all')>همه واحدها</option>
        <option value="floors" @selected(old('target_type') === 'floors')>فقط طبقات انتخاب‌شده</option>
        <option value="units" @selected(old('target_type') === 'units')>فقط واحدهای انتخاب‌شده</option>
        <option value="exclude_floors" @selected(old('target_type') === 'exclude_floors')>همه طبقات به‌جز طبقات انتخاب‌شده</option>
        <option value="exclude_units" @selected(old('target_type') === 'exclude_units')>همه واحدها به‌جز واحدهای انتخاب‌شده</option>
      </select>
    </div>
    <div id="expense-floor-picker" class="fld" style="display:none;margin-top:10px">
      <label>طبقات موردنظر</label><div class="fgrid">
        @foreach($floors as $floor)<label style="display:flex;gap:7px;align-items:center"><input type="checkbox" name="floor_numbers[]" value="{{ $floor }}" @checked(in_array((string) $floor, array_map('strval', old('floor_numbers', [])), true))> طبقه {{ $F::digits($floor) }}</label>@endforeach
      </div>@error('floor_numbers')<div class="e">{{ $message }}</div>@enderror
    </div>
    <div id="expense-unit-picker" class="fld" style="display:none;margin-top:10px">
      <label>واحدهای موردنظر</label><div class="fgrid">
        @foreach($units as $unit)<label style="display:flex;gap:7px;align-items:center"><input type="checkbox" name="unit_ids[]" value="{{ $unit->id }}" @checked(in_array((string) $unit->id, array_map('strval', old('unit_ids', [])), true))> {{ $unit->block?->name ? $unit->block->name.' - ' : '' }}واحد {{ $unit->number }} (طبقه {{ $F::digits($unit->floor) }})</label>@endforeach
      </div>@error('unit_ids')<div class="e">{{ $message }}</div>@enderror
    </div>
    <p class="muted" style="margin-top:8px">مبلغ این هزینه فقط بین واحدهای مشمول تقسیم می‌شود و واحدهای خارج از محدوده سهمی از این هزینه نمی‌پردازند.</p>
    <div class="fbar"><button class="btn" type="submit">ثبت هزینه</button></div>
  </form>
</div>
@endunless
<script>
document.addEventListener('DOMContentLoaded', function () {
  const selector = document.getElementById('target_type');
  const floors = document.getElementById('expense-floor-picker');
  const units = document.getElementById('expense-unit-picker');
  if (!selector || !floors || !units) return;
  function syncTargetPickers() {
    floors.style.display = ['floors', 'exclude_floors'].includes(selector.value) ? '' : 'none';
    units.style.display = ['units', 'exclude_units'].includes(selector.value) ? '' : 'none';
  }
  selector.addEventListener('change', syncTargetPickers);
  syncTargetPickers();
});
</script>
@endsection
