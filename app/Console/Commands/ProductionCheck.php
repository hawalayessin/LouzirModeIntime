<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

class ProductionCheck extends Command
{
    protected $signature = 'louzir:production-check {--json : Output a machine-readable report without secrets}';

    protected $description = 'Vérifie la configuration de production sans modifier les données ni envoyer de mail.';

    public function handle(): int
    {
        $checks = [];
        $add = function (string $name, bool $passed, string $detail, string $severity = 'error') use (&$checks): void {
            $checks[] = ['check' => $name, 'status' => $passed ? 'ok' : $severity, 'detail' => $detail];
        };

        $add('environment', app()->environment('production'), 'APP_ENV doit être production.');
        $add('debug', ! config('app.debug'), 'APP_DEBUG doit être false.');
        $add('installer', ! config('installer.enabled'), 'INSTALLER_ENABLED doit être false.');
        $add('https', parse_url(config('app.url'), PHP_URL_SCHEME) === 'https', 'APP_URL doit utiliser HTTPS.');
        $add('session_http_only', (bool) config('session.http_only'), 'Le cookie de session doit être HttpOnly.');
        $add('session_secure', config('session.secure') === true, 'Définir SESSION_SECURE_COOKIE=true en production.', 'warning');
        $add('config_cache', app()->configurationIsCached(), 'Mettre la configuration en cache au déploiement.', 'warning');
        $add('route_cache', app()->routesAreCached(), 'Mettre les routes en cache au déploiement.', 'warning');
        $add('async_queue', ! in_array(config('queue.default'), ['sync', 'null']), 'Utiliser une file persistante avec un worker supervisé.', 'warning');

        $broken = [];
        foreach (Route::getRoutes() as $route) {
            if ($route->getActionName() === 'Closure') {
                continue;
            }

            [$class, $method] = array_pad(explode('@', $route->getActionName()), 2, '__invoke');
            if (! class_exists($class) || ! method_exists($class, $method)
                || ! (new \ReflectionMethod($class, $method))->isPublic()) {
                $broken[] = $route->uri();
            }
        }
        $add('route_actions', $broken === [], count($broken).' action(s) introuvable(s) sur '.count(Route::getRoutes()).' routes.');

        try {
            DB::connection()->getPdo();
            $add('database', true, 'Connexion établie.');

            $weakAdmins = 0;
            foreach (DB::table('admins')->where('status', 1)->get(['password']) as $admin) {
                foreach (['admin123', 'admin', 'password', '12345678'] as $password) {
                    if (Hash::check($password, $admin->password)) {
                        $weakAdmins++;
                        break;
                    }
                }
            }
            $add('admin_passwords', $weakAdmins === 0, $weakAdmins.' compte(s) actif(s) avec un mot de passe de démonstration connu. Ce contrôle ne garantit pas la robustesse des autres mots de passe.');

            $demoProducts = DB::table('product_flat')->where('status', 1)
                ->where('url_key', 'like', 'test-louzir-demo-%')->distinct()->count('product_id');
            $add('demo_catalog', $demoProducts === 0, $demoProducts.' produit(s) de démonstration encore publiés.', 'warning');

            if (config('queue.default') === 'database') {
                $connection = config('queue.connections.database.connection');
                $table = config('queue.connections.database.table', 'jobs');
                $staleJobs = DB::connection($connection)->table($table)
                    ->where('available_at', '<', now()->subMinutes(15)->timestamp)->count();
                $add('queue_backlog', $staleJobs === 0, $staleJobs.' tâche(s) disponible(s) depuis plus de 15 minutes. Vérifier le worker et le transport e-mail.', 'warning');
            }
        } catch (\Throwable $exception) {
            report($exception);
            $add('database_checks', false, 'Échec du contrôle des données. Consulter les journaux privés.');
        }

        if ($this->option('json')) {
            $this->line(json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(['Contrôle', 'État', 'Détail'], array_map(fn ($check) => array_values($check), $checks));
            $this->comment('Ce diagnostic ne remplace pas les tests métier, un test de restauration ou un test de charge.');
        }

        return collect($checks)->contains('status', 'error') ? self::FAILURE : self::SUCCESS;
    }
}
