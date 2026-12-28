<?php
namespace App\Console\Commands;
use App\Services\BaleBotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Throwable;
class SetBaleWebhook extends Command
{
    protected $signature='bale:webhook {--info : Show webhook status without changing it}';
    protected $description='Register or inspect the official Sabkhoneh Bale bot webhook';
    public function handle(BaleBotService $bale): int
    {
        if(!$bale->configured()){ $this->error('BALE_BOT_TOKEN و BALE_BOT_USERNAME را تنظیم کنید.'); return self::FAILURE; }
        try {
            if($this->option('info')) { $this->line(json_encode($bale->getWebhookInfo(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)); return self::SUCCESS; }
            $secret=(string)config('bale.webhook_secret');
            if(strlen($secret)<32||!preg_match('/^[A-Za-z0-9_-]+$/',$secret)) throw new RuntimeException('BALE_WEBHOOK_SECRET باید حداقل ۳۲ نویسه امن URL باشد.');
            if(!str_starts_with((string)config('app.url'),'https://')) throw new RuntimeException('APP_URL باید HTTPS باشد.');
            $url=URL::route('api.bale.webhook',['secret'=>$secret]);
            $result=$bale->setWebhook($url);
            $this->info('Bale webhook registered.');
            $this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        } catch(Throwable $e) { $this->error($e->getMessage()); return self::FAILURE; }
    }
}
