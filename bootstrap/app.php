<?php

declare(strict_types=1);

use App\Console\Commands\ApplyPortfolioEventCommand;
use App\Console\Commands\NotifyBillingCommand;
use App\Console\Commands\SendMonthlyReportCommand;
use App\Console\Commands\DispatchWhatsAppOutboxCommand;
use App\Console\Commands\ReplayDeadLettersCommand;
use App\Console\Commands\SyncMarketDataCommand;
use App\Domain\AdminAuth\GoogleVerifier;
use App\Domain\AdminAuth\HttpGoogleVerifier;
use App\Http\Middleware\EnsureAdminMfa;
use App\Http\Middleware\EnsureOpsToken;
use App\Http\Middleware\EnsurePanelAdmin;
use App\Providers\BillingServiceProvider;
use App\Providers\EventServiceProvider;
use App\Providers\LlmServiceProvider;
use App\Providers\WhatsAppServiceProvider;
use App\Support\LogSmsGateway;
use App\Support\SmsGateway;
use App\Support\TwilioSmsGateway;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        health: '/up',
    )
    ->withCommands([
        ApplyPortfolioEventCommand::class,
        DispatchWhatsAppOutboxCommand::class,
        NotifyBillingCommand::class,
        SendMonthlyReportCommand::class,
        ReplayDeadLettersCommand::class,
        SyncMarketDataCommand::class,
    ])
    ->withSchedule(function (Schedule $schedule): void {
        // C07/ADR003: sincronizacao automatica e opt-in, nunca habilitada por padrao.
        if ((bool) config('market_data.scheduler.enabled', false) === true) {
            $schedule->command('market:sync')
                ->cron((string) config('market_data.scheduler.cron', '0 6 * * *'))
                ->withoutOverlapping()
                ->onFailure(static function (): void {
                    report(new \RuntimeException('market:sync falhou no agendamento.'));
                });
        }

        // Cobranca: lembretes diarios (opt-in via SCHEDULER_BILLING_ENABLED).
        if ((bool) config('billing.scheduler.enabled', false) === true) {
            $schedule->command('billing:notify --days=3')
                ->dailyAt('09:00')
                ->withoutOverlapping();
        }

        // Relatorio mensal: 1o dia do mes (opt-in via SCHEDULER_REPORT_ENABLED).
        if ((bool) config('report.scheduler.enabled', false) === true) {
            $schedule->command('report:monthly')
                ->monthlyOn(1, '08:00')
                ->withoutOverlapping();
        }
    })
    ->withProviders([
        BillingServiceProvider::class,
        EventServiceProvider::class,
        LlmServiceProvider::class,
        WhatsAppServiceProvider::class,
    ])
    ->withBindings([
        SmsGateway::class => static fn () => config('sms.driver') === 'twilio'
            ? new TwilioSmsGateway()
            : new LogSmsGateway(),
        GoogleVerifier::class => HttpGoogleVerifier::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin.mfa' => EnsureAdminMfa::class,
            'ops.token' => EnsureOpsToken::class,
            'panel.admin' => EnsurePanelAdmin::class,
        ]);
        $middleware->validateCsrfTokens(except: ['ops/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A API deve devolver erros sem expor PII; a camada de resposta do Laravel faz isso por padrao.
    })
    ->create();
