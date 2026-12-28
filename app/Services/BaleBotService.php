<?php
namespace App\Services;
use App\Models\AdminUser;
use App\Models\BaleConnection;
use App\Models\BaleLinkToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
class BaleBotService
{
    public function configured(): bool { return filled(config('bale.bot_token')) && filled(config('bale.bot_username')); }
    public function createLink(Model $account): string
    {
        if ((! $account instanceof User && ! $account instanceof AdminUser) || ! $this->configured()) throw new RuntimeException('Bale bot is not configured for this account.');
        $token = Str::random(48);
        BaleLinkToken::create(['connectable_type'=>$account::class,'connectable_id'=>$account->getKey(),'token_hash'=>hash('sha256',$token),'expires_at'=>now()->addMinutes((int)config('bale.link_ttl_minutes',10))]);
        return 'https://ble.ir/'.ltrim((string)config('bale.bot_username'),'@').'?start='.$token;
    }
    public function disconnect(Model $account): void
    {
        $account->baleConnection()->delete();
        BaleLinkToken::where('connectable_type',$account::class)->where('connectable_id',$account->getKey())->whereNull('used_at')->delete();
    }
    /** @return array{chat_id:string,text:string}|null */
    public function processUpdate(array $update): ?array
    {
        $id=filter_var($update['update_id']??null,FILTER_VALIDATE_INT);
        if($id===false||$id===null) throw new RuntimeException('Invalid Bale update_id.');
        return DB::transaction(function() use($update,$id) {
            if(DB::table('bale_webhook_updates')->insertOrIgnore(['update_id'=>$id,'received_at'=>now()])===0) return null;
            $message=$update['message']??[]; $chat=$message['chat']??[]; $chatId=$chat['id']??null; $text=trim((string)($message['text']??''));
            if(!is_scalar($chatId)||($chat['type']??null)!=='private'||$text==='') return null;
            if(!preg_match('/^\/start(?:@[-_A-Za-z0-9]+)?(?:\s+([A-Za-z0-9_-]{32,80}))?$/u',$text,$m)) {
                return ['chat_id'=>(string)$chatId,'text'=>'سلام! برای اتصال حساب، از داخل پروفایل صابخونه گزینه «اتصال به بله» را انتخاب کنید.'];
            }
            $token=$m[1]??'';
            if($token==='') return ['chat_id'=>(string)$chatId,'text'=>'به بازوی رسمی صابخونه خوش آمدید. برای اتصال حساب، لینک اختصاصی را از پروفایل صابخونه دریافت کنید.'];
            $link=BaleLinkToken::where('token_hash',hash('sha256',$token))->whereNull('used_at')->where('expires_at','>',now())->lockForUpdate()->first();
            if(!$link||!in_array($link->connectable_type,[User::class,AdminUser::class],true)) return ['chat_id'=>(string)$chatId,'text'=>'لینک اتصال معتبر نیست یا منقضی شده است. از داخل صابخونه لینک تازه بسازید.'];
            $taken=BaleConnection::where('chat_id',(string)$chatId)->where(function($q)use($link){$q->where('connectable_type','!=',$link->connectable_type)->orWhere('connectable_id','!=',$link->connectable_id);})->exists();
            if($taken) return ['chat_id'=>(string)$chatId,'text'=>'این حساب بله قبلاً به حساب دیگری در صابخونه متصل شده است.'];
            BaleConnection::updateOrCreate(['connectable_type'=>$link->connectable_type,'connectable_id'=>$link->connectable_id],['chat_id'=>(string)$chatId,'connected_at'=>now()]);
            $link->forceFill(['used_at'=>now()])->save();
            return ['chat_id'=>(string)$chatId,'text'=>'حساب بله شما با موفقیت به صابخونه متصل شد. ✅'];
        });
    }
    public function sendMessage(string $chatId,string $text): array { return $this->api('sendMessage',['chat_id'=>$chatId,'text'=>$text]); }
    public function getMe(): array { return $this->api('getMe'); }
    public function setWebhook(string $url): array { return $this->api('setWebhook',['url'=>$url]); }
    public function getWebhookInfo(): array { return $this->api('getWebhookInfo'); }
    private function api(string $method,array $payload=[]): array
    {
        $token=(string)config('bale.bot_token'); if($token==='') throw new RuntimeException('BALE_BOT_TOKEN is not configured.');
        $response=Http::timeout((int)config('bale.request_timeout',10))->asJson()->post("https://tapi.bale.ai/bot{$token}/{$method}",$payload);
        if(!$response->successful()||!$response->json('ok')) throw new RuntimeException('Bale API request failed: '.substr((string)$response->body(),0,300));
        return (array)$response->json();
    }
}
