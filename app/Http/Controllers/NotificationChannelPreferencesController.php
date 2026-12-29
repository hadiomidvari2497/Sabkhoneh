<?php

namespace App\Http\Controllers;

use App\Services\NotificationChannelPreferences;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationChannelPreferencesController extends Controller
{
    public function showUser(Request $request, NotificationChannelPreferences $preferences)
    {
        $account = $request->user();

        return view('notifications.settings', [
            'channelPreferences' => $preferences->for($account),
            'channelTemplateLabels' => NotificationChannelPreferences::TEMPLATES,
            'preferencesRoute' => route('profile.notification-channels'),
            'isAdmin' => false,
        ]);
    }

    public function showAdmin(NotificationChannelPreferences $preferences)
    {
        $account = Auth::guard('admin')->user();

        return view('notifications.settings', [
            'channelPreferences' => $preferences->for($account),
            'channelTemplateLabels' => NotificationChannelPreferences::ADMIN_TEMPLATES,
            'preferencesRoute' => route('admin.account.notification-channels.update'),
            'isAdmin' => true,
        ]);
    }

    public function user(Request $request, NotificationChannelPreferences $preferences)
    {
        $data = $request->validate(['channels' => ['required', 'array']]);
        $preferences->save($request->user(), $data['channels']);
        return redirect()->route('profile.notification-channels.edit')->with('status', 'تنظیمات کانال اعلان‌ها ذخیره شد.');
    }

    public function admin(Request $request, NotificationChannelPreferences $preferences)
    {
        $data = $request->validate(['channels' => ['required', 'array']]);
        $preferences->save(Auth::guard('admin')->user(), $data['channels']);
        return redirect()->route('admin.account.notification-channels')->with('status', 'تنظیمات کانال اعلان‌ها ذخیره شد.');
    }
}
