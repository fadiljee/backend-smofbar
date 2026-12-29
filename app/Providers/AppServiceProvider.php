<?php

namespace App\Providers;

use App\Models\BestEmployeeAward;
use App\Models\BimtekArchive;
use App\Models\DisciplineRecord;
use App\Models\Employee;
use App\Models\EvaluationPeriod;
use App\Models\EvaluationResponse;
use App\Models\Innovation;
use App\Models\Link;
use App\Models\News;
use App\Models\NewsArchive;
use App\Models\NewsSource;
use App\Models\Page;
use App\Models\Partner;
use App\Models\PpnpnEvaluation;
use App\Models\ProductionPillar;
use App\Models\ProductionSurvey;
use App\Models\SektoralAgenda;
use App\Models\SektoralModule;
use App\Models\Slide;
use App\Models\Team;
use App\Models\TeamCard;
use App\Models\User;
use App\Models\ZiEvidence;
use App\Models\ZiPillar;
use App\Observers\ActivityLogObserver;
use App\Policies\TeamContentPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! app()->isProduction());
        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());

        if (app()->isProduction()) {
            URL::forceScheme('https');
        }

        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            $base = rtrim((string) config('smofbar.frontend_url', config('app.url')), '/');

            return "{$base}/reset-password?token=".urlencode($token).'&email='.urlencode((string) $user->email);
        });

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(10)->by($r->ip()),
            Limit::perMinute(5)->by(strtolower((string) $r->input('login'))),
        ]);

        foreach ([
            Link::class,
            TeamCard::class,
            News::class,
            NewsArchive::class,
            NewsSource::class,
            Partner::class,
            ProductionPillar::class,
            ProductionSurvey::class,
            SektoralAgenda::class,
            SektoralModule::class,
            BimtekArchive::class,
            ZiPillar::class,
            ZiEvidence::class,
            Slide::class,
            Employee::class,
            DisciplineRecord::class,
            BestEmployeeAward::class,
            PpnpnEvaluation::class,
            EvaluationPeriod::class,
            EvaluationResponse::class,
        ] as $model) {
            Gate::policy($model, TeamContentPolicy::class);
        }

        foreach ([
            Team::class,
            Page::class,
            Innovation::class,
            Link::class,
            News::class,
            NewsSource::class,
            Partner::class,
            ProductionPillar::class,
            ProductionSurvey::class,
            SektoralAgenda::class,
            SektoralModule::class,
            BimtekArchive::class,
            ZiPillar::class,
            ZiEvidence::class,
            Slide::class,
            Employee::class,
            DisciplineRecord::class,
            BestEmployeeAward::class,
            PpnpnEvaluation::class,
            EvaluationPeriod::class,
        ] as $observed) {
            $observed::observe(ActivityLogObserver::class);
        }
    }
}
