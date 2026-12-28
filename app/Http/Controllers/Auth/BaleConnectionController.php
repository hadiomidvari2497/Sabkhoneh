<?php
namespace App\Http\Controllers\Auth;
use App\Http\Controllers\Controller;
use App\Services\BaleBotService;
use Illuminate\Http\Request;
use Throwable;
class BaleConnectionController extends Controller
{
    public function show(Request $request,BaleBotService $bale)
    {
        return view('bale.connection',['connection'=>$request->user()->baleConnection,'baleConfigured'=>$bale->configured()]);
    }
    public function connect(Request $request,BaleBotService $bale)
    {
        try { $link=$bale->createLink($request->user()); }
        catch(Throwable $e) { report($e); return back()->withErrors(['bale'=>'ساخت لینک اتصال بله ممکن نشد. تنظیمات بازو را بررسی کنید.']); }
        return redirect()->route('profile.bale')->with('bale_link',$link);
    }
    public function disconnect(Request $request,BaleBotService $bale)
    {
        $bale->disconnect($request->user());
        return redirect()->route('profile.bale')->with('status','اتصال بله از حساب شما قطع شد.');
    }
}
