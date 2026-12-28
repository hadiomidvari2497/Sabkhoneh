<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Services\BaleBotService;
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
    public function disconnect(BaleBotService $bale)
    {
        $bale->disconnect(Auth::guard('admin')->user());
        return redirect()->route('admin.account.bale')->with('status','اتصال بله از حساب مدیر قطع شد.');
    }
}
