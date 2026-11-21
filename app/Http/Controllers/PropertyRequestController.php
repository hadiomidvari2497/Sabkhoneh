<?php

namespace App\Http\Controllers;

use App\Models\PropertyListing;
use App\Models\PropertyRequest;
use App\Models\PropertyRequestOffer;
use App\Models\PropertyListingInquiry;
use App\Notifications\PropertyListingNotification;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PropertyRequestController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'request_type' => ['nullable', Rule::in(['buy', 'rent'])],
            'property_type' => ['nullable', Rule::in(array_keys(PropertyListing::PROPERTY_TYPES))],
            'city' => ['nullable', 'string', 'max:100'],
            'neighborhood' => ['nullable', 'string', 'max:120'],
        ]);

        $requests = PropertyRequest::query()->open()->with('user')
            ->when($filters['request_type'] ?? null, fn ($q, $v) => $q->where('request_type', $v))
            ->when($filters['property_type'] ?? null, fn ($q, $v) => $q->where('property_type', $v))
            ->when($filters['city'] ?? null, fn ($q, $v) => $q->where('city', 'like', '%'.$v.'%'))
            ->when($filters['neighborhood'] ?? null, fn ($q, $v) => $q->where('neighborhood', 'like', '%'.$v.'%'))
            ->latest()->paginate(12)->withQueryString();

        return view('property-requests.index', compact('requests'));
    }

    public function create(Request $request)
    {
        $type = $request->query('request_type') === 'rent' ? 'rent_request' : 'buy_request';

        return redirect()->route('properties.create', ['listing_type' => $type]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'request_type' => ['required', Rule::in(['buy', 'rent'])],
            'property_type' => ['required', Rule::in(array_keys(PropertyListing::PROPERTY_TYPES))],
            'province' => ['nullable', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'neighborhood' => ['nullable', 'string', 'max:120'],
            'min_budget' => ['nullable', 'integer', 'min:0'],
            'max_budget' => ['nullable', 'integer', 'min:0'],
            'min_area' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'max_area' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:30'],
            'description' => ['required', 'string', 'min:15', 'max:3000'],
        ]);

        if (isset($data['min_budget'], $data['max_budget']) && $data['max_budget'] < $data['min_budget']) {
            throw ValidationException::withMessages(['max_budget' => 'حداکثر بودجه باید برابر یا بیشتر از حداقل بودجه باشد.']);
        }
        if (isset($data['min_area'], $data['max_area']) && $data['max_area'] < $data['min_area']) {
            throw ValidationException::withMessages(['max_area' => 'حداکثر متراژ باید برابر یا بیشتر از حداقل متراژ باشد.']);
        }

        $data['user_id'] = $request->user()->id;
        $data['status'] = 'open';
        $data['expires_at'] = now()->addDays(30);
        $propertyRequest = PropertyRequest::create($data);

        return redirect()->route('property-requests.show', $propertyRequest)
            ->with('status', 'درخواست ملک شما با موفقیت ثبت شد و به مدت ۳۰ روز در بازار نمایش داده می‌شود.');
    }

    public function show(PropertyRequest $propertyRequest)
    {
        abort_unless($propertyRequest->status === 'open' || auth()->id() === $propertyRequest->user_id, 404);
        $propertyRequest->load(['user', 'offers.user', 'offers.listing']);
        $myListings = auth()->check()
            ? PropertyListing::published()->where('user_id', auth()->id())
                ->where('listing_type', $propertyRequest->request_type === 'rent' ? 'rent' : 'sale')
                ->where('property_type', $propertyRequest->property_type)
                ->latest()->get()
            : collect();

        return view('property-requests.show', compact('propertyRequest', 'myListings'));
    }

    public function mine(Request $request)
    {
        $requests = PropertyRequest::where('user_id', $request->user()->id)
            ->withCount('offers')->latest()->paginate(10, ['*'], 'requests_page');
        $sentOffers = PropertyRequestOffer::where('user_id', $request->user()->id)
            ->with(['propertyRequest', 'listing'])->latest()->paginate(10, ['*'], 'offers_page');

        return view('property-requests.mine', compact('requests', 'sentOffers'));
    }

    public function offer(Request $request, PropertyRequest $propertyRequest)
    {
        abort_unless($propertyRequest->status === 'open' && $propertyRequest->user_id !== $request->user()->id, 403);

        $data = $request->validate([
            'property_listing_id' => ['required', 'integer', Rule::exists('property_listings', 'id')->where('user_id', $request->user()->id)->where('status', 'active')],
            'message' => ['required', 'string', 'min:10', 'max:1500'],
        ]);

        $listing = PropertyListing::published()->whereKey($data['property_listing_id'])
            ->where('user_id', $request->user()->id)
            ->where('listing_type', $propertyRequest->request_type === 'rent' ? 'rent' : 'sale')
            ->where('property_type', $propertyRequest->property_type)
            ->firstOrFail();

        PropertyRequestOffer::firstOrCreate(
            ['property_request_id' => $propertyRequest->id, 'property_listing_id' => $listing->id],
            ['user_id' => $request->user()->id, 'message' => $data['message'], 'status' => 'pending']
        );

        return back()->with('status', 'پیشنهاد ملک شما برای متقاضی ارسال شد.');
    }

    public function updateOffer(Request $request, PropertyRequest $propertyRequest, PropertyRequestOffer $offer)
    {
        abort_unless($propertyRequest->user_id === $request->user()->id, 403);
        abort_unless($offer->property_request_id === $propertyRequest->id, 404);

        $data = $request->validate(['status' => ['required', Rule::in(['accepted', 'rejected'])]]);
        abort_unless($offer->status === 'pending' || $offer->status === $data['status'], 422);

        if ($data['status'] === 'rejected') {
            $offer->update(['status' => 'rejected']);

            return back()->with('status', 'پیشنهاد رد شد.');
        }

        $listing = $offer->listing()->with('user')->firstOrFail();
        abort_unless($listing->status === 'active' && (! $listing->expires_at || $listing->expires_at->isFuture()), 422);

        $inquiry = PropertyListingInquiry::query()
            ->where('property_listing_id', $listing->id)
            ->where('sender_user_id', $propertyRequest->user_id)
            ->where('recipient_user_id', $listing->user_id)
            ->latest('id')
            ->first();

        if (! $inquiry) {
            $inquiry = PropertyListingInquiry::create([
                'property_listing_id' => $listing->id,
                'sender_user_id' => $propertyRequest->user_id,
                'recipient_user_id' => $listing->user_id,
                'sender_name' => $propertyRequest->user?->display_name ?? 'متقاضی',
                'message' => 'پیشنهاد آگهی «'.$listing->title.'» برای درخواست ملک شما پذیرفته شد.',
                'status' => 'new',
            ]);

            $inquiry->messages()->create([
                'sender_user_id' => $propertyRequest->user_id,
                'body' => 'سلام، پیشنهاد شما برای درخواست ملک من پذیرفته شد. برای هماهنگی بیشتر در خدمت‌تان هستم.',
            ]);
        } else {
            $inquiry->forceFill(['status' => 'new', 'updated_at' => now()])->save();
        }

        $offer->update(['status' => 'accepted']);

        $listing->user?->notify(new PropertyListingNotification(
            event: 'chat_message_received',
            title: 'پیشنهاد ملک پذیرفته شد',
            message: 'متقاضی درخواست ملک، پیشنهاد شما برای آگهی «'.$listing->title.'» را پذیرفته و گفتگوی مستقیم ایجاد شده است.',
            url: route('properties.chat.show', $inquiry),
            level: 'info',
            listingId: $listing->id,
        ));

        return redirect()->route('properties.chat.show', $inquiry)
            ->with('status', 'پیشنهاد پذیرفته شد و گفتگوی مستقیم با آگهی‌دهنده ایجاد شد.');
    }

    public function close(Request $request, PropertyRequest $propertyRequest)
    {
        abort_unless($propertyRequest->user_id === $request->user()->id, 403);
        $propertyRequest->update(['status' => 'closed']);

        return redirect()->route('property-requests.mine')->with('status', 'درخواست ملک بسته شد.');
    }
}
