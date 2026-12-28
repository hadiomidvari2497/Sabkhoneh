<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Services\BaleBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;
class BaleWebhookController extends Controller
{
    public function __invoke(Request $request,string $secret,BaleBotService $bale): JsonResponse
    {
        $expected=(string)config('bale.webhook_secret');
        if($expected===''||!hash_equals($expected,$secret)) return response()->json(['ok'=>false],404);
        try {
            $reply=$bale->processUpdate($request->json()->all());
            if($reply) $bale->sendMessage($reply['chat_id'],$reply['text']);
        } catch(Throwable $exception) {
            report($exception);
            return response()->json(['ok'=>false],500);
        }
        return response()->json(['ok'=>true]);
    }
}
