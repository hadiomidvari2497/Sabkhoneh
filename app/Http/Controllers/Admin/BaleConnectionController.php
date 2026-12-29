<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Services\BaleBotService;
use App\Services\AdminTelegramService;
use App\Services\NotificationChannelPreferences;
use Illuminate\Support\Facades\Auth;
use Throwable;
class BaleConnectionController extends Controller
{
    public function show(BaleBotService $bale, NotificationChannelPreferences $preferences)
    {
        $admin=Auth::guard('admin')->user();
        return view('admin.account.bale',[
            'me'=>$admin, 'connection'=>$admin->baleConnection, 'baleConfigured'=>$bale->configured(),
            'channelPreferences'=>$preferences->for($admin), 'preferencesRoute'=>route('admin.account.bale.preferences'), 'channelTemplateLabels'=>NotificationChannelPreferences::ADMIN_TEMPLATES, 'isAdmin'=>true,
        ]);
    }
    public function connect(BaleBotService $bale)
    {
        try { $link=$bale->createLink(Auth::guard('admin')->user()); }
        catch(Throwable $e) { report($e); return back()->withErrors(['bale'=>'ساخت لینک اتصال بله ممکن نشد. تنظیمات بازو را بررسی کنید.']); }
        return redirect()->route('admin.account.bale')->with('bale_link',$link);
    }
    public function testNotification(AdminTelegramService $notifications)
    {
        $admin = Auth::guard('admin')->user();
        try {
            if (! $notifications->sendTestToAdmin($admin)) {
                return redirect()->route('admin.account.notification-channels')->withErrors(['notification_test' => 'ارسال اعلان آزمایشی از هیچ‌کدام از کانال‌های انتخاب‌شده موفق نبود. اتصال و تأیید کانال‌ها را بررسی کنید.']);
            }
        } catch (Throwable $e) {
            report($e);
            return redirect()->route('admin.account.notification-channels')->withErrors(['notification_test' => 'ارسال اعلان آزمایشی ناموفق بود. تنظیمات کانال‌ها را بررسی کنید.']);
        }

        return redirect()->route('admin.account.notification-channels')->with('status', 'اعلان آزمایشی از کانال‌های انتخاب‌شده ارسال شد.');
    }

    public function disconnect(BaleBotService $bale)
    {
        $bale->disconnect(Auth::guard('admin')->user());
        return redirect()->route('admin.account.bale')->with('status','اتصال بله از حساب مدیر قطع شد.');
    }
}
