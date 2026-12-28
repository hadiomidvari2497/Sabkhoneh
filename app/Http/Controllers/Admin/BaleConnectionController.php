<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Services\BaleBotService;
use Illuminate\Support\Facades\Auth;
use Throwable;
class BaleConnectionController extends Controller
{
    public function show(BaleBotService $bale)
    {
        $admin=Auth::guard('admin')->user();
        return view('admin.account.bale',['me'=>$admin,'connection'=>$admin->baleConnection,'baleConfigured'=>$bale->configured()]);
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
