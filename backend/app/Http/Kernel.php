<?php

use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Console\Scheduling\Schedule;


class Kernel extends HttpKernel
{
  
protected $middlewareGroups = [
  'api' => [
    \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
    'throttle:api',
    \Illuminate\Routing\Middleware\SubstituteBindings::class,
],

  'web' => [
    \App\Http\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \App\Http\Middleware\VerifyCsrfToken::class,
    \Illuminate\Routing\Middleware\SubstituteBindings::class,
],
];

protected function schedule(Schedule $schedule)
    {
        // Vérifier tous les IDs YouTube une fois par semaine
        $schedule->call(function () {
            $courseService = app(CourseGeneratorService::class);
            $courseService->refreshYouTubeIds();
        })->weekly()->mondays()->at('03:00');
        
        // Rechercher des vidéos fraîches pour chaque catégorie une fois par mois
        $categories = ['basiques', 'pâtisserie', 'cuisine française', 'cuisine internationale', 'nutrition'];
        
        foreach ($categories as $index => $category) {
            // Échelonner les mises à jour pour éviter de surcharger l'API
            $day = ($index + 1) * 5; // Jours 5, 10, 15, 20, 25 du mois
            
            $schedule->call(function () use ($category) {
                $courseService = app(CourseGeneratorService::class);
                $courseService->updateYouTubeIdsForCategory($category);
            })->monthlyOn($day, '04:00');
        }
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }

}
