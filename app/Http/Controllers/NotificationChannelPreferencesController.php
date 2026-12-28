<?php

namespace App\Http\Controllers;

use App\Services\NotificationChannelPreferences;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationChannelPreferencesController extends Controller
{
    public function user(Request $request, NotificationChannelPreferences $preferences)
    {
        $data = $request->validate(['channels' => ['required', 'array']]);
        $preferences->save($request->user(), $data['channels']);
        return back()->with('status', 'تنظیمات کانال اعلان‌ها ذخیره شد.');
    }

    public function admin(Request $request, NotificationChannelPreferences $preferences)
    {
        $data = $request->validate(['channels' => ['required', 'array']]);
        $preferences->save(Auth::guard('admin')->user(), $data['channels']);
        return back()->with('status', 'تنظیمات کانال اعلان‌ها ذخیره شد.');
    }
}
