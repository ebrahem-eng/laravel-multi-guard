<?php

namespace Ebrahemalwish\LaravelMultiGuard\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MakeMultiGuardCommand extends Command
{
    protected $signature   = 'multi-guard:build';
    protected $description = 'Scaffold multiple authentication guards with all required files.';

    /** @var array<array{name:string, type:string, driver:string}> */
    private array $guards = [];

    public function handle(): int
    {
        $this->info('');
        $this->info('╔══════════════════════════════════════╗');
        $this->info('║        Bro Multi Guard Builder       ║');
        $this->info('╚══════════════════════════════════════╝');
        $this->info('');

        // ── 1. How many guards? ──────────────────────────────────────────
        $count = $this->askGuardCount();

        // ── 2. Collect guard info ────────────────────────────────────────
        for ($i = 1; $i <= $count; $i++) {
            $this->info('');
            $this->info("── Guard #{$i} ──────────────────────────────");

            $name   = $this->askGuardName($i);
            $type   = $this->choice("Is <comment>{$name}</comment> a web or API guard?", ['web', 'api'], 0);
            $driver = 'session';

            if ($type === 'api') {
                $driver = $this->choice(
                    "Which API driver for <comment>{$name}</comment>?",
                    ['jwt', 'passport'],
                    0
                );
            }

            $this->guards[] = ['name' => $name, 'type' => $type, 'driver' => $driver];
            $this->info("  ✓ Guard <comment>{$name}</comment> ({$type}" . ($type === 'api' ? "/{$driver}" : '') . ') registered.');
        }

        // ── 3. Build everything ──────────────────────────────────────────
        $this->info('');
        $this->info('Building files…');
        $this->info('');

        $laravelVersion = $this->getLaravelMajorVersion();
        $this->info("  Detected Laravel {$laravelVersion}.x");

        foreach ($this->guards as $guard) {
            $this->scaffold($guard, $laravelVersion);
        }

        // ── 4. Global config / bootstrap updates ────────────────────────
        $this->updateAuthConfig();
        $this->registerRoutes($laravelVersion);
        $this->registerMiddleware($laravelVersion);
        $this->registerSeederInDatabaseSeeder();
        $this->publishCssAsset();

        $this->info('');
        $this->info('╔══════════════════════════════════════════════════════╗');
        $this->info('║  ✓ All guards scaffolded successfully!               ║');
        $this->info('║                                                      ║');
        $this->info('║  Next steps:                                         ║');
        $this->info('║  1. Run: php artisan migrate                         ║');
        $this->info('║  2. Run: php artisan db:seed                         ║');
        $this->info('╚══════════════════════════════════════════════════════╝');
        $this->info('');

        return self::SUCCESS;
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    private function askGuardCount(): int
    {
        while (true) {
            $input = $this->ask('How many guards do you want to create?');
            if (is_numeric($input) && (int) $input > 0) {
                return (int) $input;
            }
            $this->error('Invalid input. Please enter a positive integer.');
        }
    }

    private function askGuardName(int $index): string
    {
        while (true) {
            $name = $this->ask("Enter the name of guard #{$index} (e.g. admin, vendor)");
            $name = trim($name);
            if ($name !== '' && preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $name)) {
                return Str::lower($name);
            }
            $this->error('Invalid name. Use only letters, numbers, and underscores, starting with a letter.');
        }
    }

    private function getLaravelMajorVersion(): int
    {
        return (int) app()->version();
    }

    // ── Scaffolding ────────────────────────────────────────────────────────

    private function scaffold(array $guard, int $laravelVersion): void
    {
        $name = $guard['name'];
        $this->line("  Scaffolding <comment>{$name}</comment>…");

        $this->createMigration($name);
        $this->createModel($name);
        $this->createMiddleware($guard);
        $this->createResource($name);

        if ($guard['type'] === 'web') {
            $this->createWebController($name);
            $this->createWebAuthController($name);
            $this->createWebRoute($name);
            $this->createWebViews($name);
        } else {
            $this->createApiAuthController($name, $guard['driver']);
            $this->createApiRoute($name);
        }

        $this->createSeeder($name);
        $this->line("    ✓ <info>{$name}</info> done.");
    }

    // ── Migration ──────────────────────────────────────────────────────────

    private function createMigration(string $guardName): void
    {
        $table     = Str::plural($guardName);
        $timestamp = now()->format('Y_m_d_His');
        $filename  = "{$timestamp}_create_{$table}_table.php";
        $path      = database_path("migrations/{$filename}");

        $className = 'Create' . Str::studly($table) . 'Table';

        $content = <<<PHP
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('{$table}', function (Blueprint \$table) {
            \$table->id();
            \$table->string('name');
            \$table->string('email')->unique();
            \$table->timestamp('email_verified_at')->nullable();
            \$table->string('password');
            \$table->enum('gender', ['male', 'female'])->default('male');
            \$table->enum('status', ['active', 'inactive'])->default('active');
            \$table->integer('age')->nullable();
            \$table->date('birthday')->nullable();
            \$table->string('phone');
            \$table->string('img')->nullable();
            \$table->timestamp('last_login_at')->nullable();
            \$table->string('last_login_ip')->nullable();
            \$table->rememberToken();
            \$table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{$table}');
    }
};
PHP;

        File::put($path, $content);
    }

    // ── Model ──────────────────────────────────────────────────────────────

    private function createModel(string $guardName): void
    {
        $modelName = Str::studly($guardName);
        $path      = app_path("Models/{$modelName}.php");

        $content = <<<PHP
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class {$modelName} extends Authenticatable
{
    use HasFactory, Notifiable;

    protected \$guard = '{$guardName}';

    protected \$fillable = [
        'name',
        'email',
        'email_verified_at',
        'password',
        'gender',
        'status',
        'age',
        'birthday',
        'phone',
        'img',
        'last_login_at',
        'last_login_ip',
    ];

    protected \$hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
        ];
    }
}
PHP;

        File::ensureDirectoryExists(app_path('Models'));
        File::put($path, $content);
    }

    // ── Middleware ─────────────────────────────────────────────────────────

    private function createMiddleware(array $guard): void
    {
        $guardName     = $guard['name'];
        $className     = Str::studly($guardName) . 'AuthMiddleware';
        $middlewarePath = app_path("Http/Middleware/{$className}.php");

        if ($guard['type'] === 'web') {
            $handle = <<<PHP

    public function handle(Request \$request, Closure \$next): Response
    {
        if (!Auth::guard('{$guardName}')->check()) {
            return redirect()->route('{$guardName}.login.page')->with('error_message', 'Invalid email or password');
        }

        if (Auth::guard('{$guardName}')->user()->status === 'inactive') {
            Auth::guard('{$guardName}')->logout();
            return redirect()->route('{$guardName}.login.page')->with('error_message', 'Your account is inactive.');
        }

        return \$next(\$request);
    }
PHP;
        } else {
            $handle = <<<PHP

    public function handle(Request \$request, Closure \$next): Response
    {
        if (!Auth::guard('{$guardName}')->check()) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        if (Auth::guard('{$guardName}')->user()->status === 'inactive') {
            Auth::guard('{$guardName}')->logout();
            return response()->json(['message' => 'Your account is inactive.'], 401);
        }

        return \$next(\$request);
    }
PHP;
        }

        $content = <<<PHP
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class {$className}
{{$handle}
}
PHP;

        File::ensureDirectoryExists(app_path('Http/Middleware'));
        File::put($middlewarePath, $content);
    }

    // ── Resource ───────────────────────────────────────────────────────────

    private function createResource(string $guardName): void
    {
        $resourceName  = Str::studly($guardName) . 'Resource';
        $resourcePath  = app_path("Http/Resources/{$resourceName}.php");

        $content = <<<PHP
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class {$resourceName} extends JsonResource
{
    public function toArray(Request \$request): array
    {
        return [
            'id'                => \$this->id,
            'name'              => \$this->name,
            'email'             => \$this->email,
            'email_verified_at' => \$this->email_verified_at,
            'gender'            => \$this->gender,
            'status'            => \$this->status,
            'age'               => \$this->age,
            'birthday'          => \$this->birthday,
            'phone'             => \$this->phone,
            'img'               => \$this->img,
            'last_login_at'     => \$this->last_login_at,
            'last_login_ip'     => \$this->last_login_ip,
            'created_at'        => \$this->created_at,
            'updated_at'        => \$this->updated_at,
        ];
    }
}
PHP;

        File::ensureDirectoryExists(app_path('Http/Resources'));
        File::put($resourcePath, $content);
    }

    // ── Web Controllers ────────────────────────────────────────────────────

    private function createWebController(string $guardName): void
    {
        $studly    = Str::studly($guardName);
        $dir       = app_path("Http/Controllers/{$studly}");
        $className = "{$studly}Controller";

        $content = <<<PHP
<?php

namespace App\Http\Controllers\\{$studly};

use App\Http\Controllers\Controller;

class {$className} extends Controller
{
    public function index()
    {
        return view('{$guardName}.dashboard');
    }
}
PHP;

        File::ensureDirectoryExists($dir);
        File::put("{$dir}/{$className}.php", $content);
    }

    private function createWebAuthController(string $guardName): void
    {
        $studly = Str::studly($guardName);
        $dir    = app_path("Http/Controllers/{$studly}/Auth");

        $content = <<<PHP
<?php

namespace App\Http\Controllers\\{$studly}\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function loginPage()
    {
        return view('{$guardName}.Auth.login');
    }

    public function login(Request \$request)
    {
        \$credentials = \$request->validate([
            'email'    => 'required|email',
            'password' => [
                'required',
                'min:8',
                'max:20',
                'string',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@\$!%*?&])[A-Za-z\d@\$!%*?&]{8,20}\$/',
            ],
        ]);

        if (auth()->guard('{$guardName}')->attempt(\$credentials)) {
            \$request->session()->regenerate();
            return redirect()->route('{$guardName}.dashboard');
        }

        return back()
            ->withInput(\$request->only('email'))
            ->with('error_message', 'Invalid email or password');
    }

    public function logout()
    {
        Auth::guard('{$guardName}')->logout();
        return redirect()->route('{$guardName}.login.page');
    }
}
PHP;

        File::ensureDirectoryExists($dir);
        File::put("{$dir}/AuthController.php", $content);
    }

    // ── API Controllers ────────────────────────────────────────────────────

    private function createApiAuthController(string $guardName, string $driver): void
    {
        $studly       = Str::studly($guardName);
        $resourceName = "{$studly}Resource";
        $modelName    = $studly;
        // Directory uses lowercase v1 — namespace must match exactly
        $dir          = app_path("Http/Controllers/{$studly}/v1/Auth");
        // PHP namespace: App\Http\Controllers\Doctor\v1\Auth  (v1 lowercase — valid PHP)
        $namespace    = "App\\Http\\Controllers\\{$studly}\\v1\\Auth";

        $loginBody = $driver === 'jwt'
            ? $this->jwtLoginBody($guardName, $resourceName, $modelName)
            : $this->passportLoginBody($guardName, $resourceName, $modelName);

        $content = <<<PHP
<?php

namespace {$namespace};

use App\Http\Controllers\Controller;
use App\Http\Resources\\{$resourceName};
use App\Models\\{$modelName};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
{$loginBody}
}
PHP;

        File::ensureDirectoryExists($dir);
        File::put("{$dir}/AuthController.php", $content);
    }

    private function jwtLoginBody(string $guardName, string $resourceName, string $modelName): string
    {
        return <<<PHP
    public function loginEmail(Request \$request)
    {
        \$credentials = \$request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        if (!\$token = Auth::guard('{$guardName}')->attempt(\$credentials)) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        \$user = Auth::guard('{$guardName}')->user();

        if (\$user->status === 'inactive') {
            Auth::guard('{$guardName}')->logout();
            return response()->json(['message' => 'Your account is inactive.'], 401);
        }

        \$user->update([
            'last_login_at' => now(),
            'last_login_ip' => \$request->ip(),
        ]);

        return response()->json([
            'message' => 'Login successful',
            'token'   => \$token,
            'data'    => new {$resourceName}(\$user),
        ]);
    }
PHP;
    }

    private function passportLoginBody(string $guardName, string $resourceName, string $modelName): string
    {
        return <<<PHP
    public function loginEmail(Request \$request)
    {
        \$request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        \$user = {$modelName}::where('email', \$request->email)->first();

        if (!\$user || !Hash::check(\$request->password, \$user->password)) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        if (\$user->status === 'inactive') {
            return response()->json(['message' => 'Your account is inactive.'], 401);
        }

        \$user->update([
            'last_login_at' => now(),
            'last_login_ip' => \$request->ip(),
        ]);

        \$token = \$user->createToken('{$guardName}-token')->accessToken;

        return response()->json([
            'message' => 'Login successful',
            'token'   => \$token,
            'data'    => new {$resourceName}(\$user),
        ]);
    }
PHP;
    }

    // ── Routes ─────────────────────────────────────────────────────────────

    private function createWebRoute(string $guardName): void
    {
        $studly  = Str::studly($guardName);
        $content = <<<PHP
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\\{$studly}\Auth\AuthController;
use App\Http\Controllers\\{$studly}\\{$studly}Controller;

Route::get('/login', [AuthController::class, 'loginPage'])->name('login.page');
Route::post('/login/check', [AuthController::class, 'login'])->name('login');

Route::group(['middleware' => ['{$guardName}.auth']], function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // ── Dashboard ──────────────────────────────────────────────────────
    Route::get('/dashboard', [{$studly}Controller::class, 'index'])->name('dashboard');
});
PHP;

        File::put(base_path("routes/{$guardName}.php"), $content);
    }

    private function createApiRoute(string $guardName): void
    {
        $studly = Str::studly($guardName);
        // Build the use line as a plain string — avoids \v being interpreted as vertical-tab
        // inside a double-quoted heredoc. Result: use App\Http\Controllers\Doctor\v1\Auth\AuthController;
        $useController = 'use App\\Http\\Controllers\\' . $studly . '\\v1\\Auth\\AuthController;';

        $content = <<<PHP
<?php

use Illuminate\Support\Facades\Route;
{$useController}

Route::group(['prefix' => 'api/v1'], function () {
    Route::group(['prefix' => 'auth'], function () {
        Route::group(['controller' => AuthController::class], function () {
            Route::post('/login-email', 'loginEmail');
        });
    });
});
PHP;

        File::put(base_path("routes/{$guardName}.php"), $content);
    }

    // ── Views ──────────────────────────────────────────────────────────────

    private function createWebViews(string $guardName): void
    {
        $dashboardPath = resource_path("views/{$guardName}/dashboard.blade.php");
        $loginPath     = resource_path("views/{$guardName}/Auth/login.blade.php");

        File::ensureDirectoryExists(resource_path("views/{$guardName}/Auth"));

        File::put($dashboardPath, $this->dashboardBlade($guardName));
        File::put($loginPath,     $this->loginBlade($guardName));
    }

    private function dashboardBlade(string $guardName): string
    {
        // Full Aurora dashboard (guard-agnostic)
        return file_get_contents(__DIR__ . '/../../stubs/views/dashboard.blade.php.stub');
    }

    private function loginBlade(string $guardName): string
    {
        $stub = file_get_contents(__DIR__ . '/../../stubs/views/login.blade.php.stub');
        // Replace route placeholders
        return str_replace('{{GUARD_NAME}}', $guardName, $stub);
    }

    // ── Seeder ─────────────────────────────────────────────────────────────

    private function createSeeder(string $guardName): void
    {
        $studly      = Str::studly($guardName);
        $seederClass = "{$studly}Seeder";
        $modelName   = $studly;
        $table       = Str::plural($guardName);

        $content = <<<PHP
<?php

namespace Database\Seeders;

use App\Models\\{$modelName};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class {$seederClass} extends Seeder
{
    public function run(): void
    {
        {$modelName}::firstOrCreate(
            ['email' => '{$guardName}@example.com'],
            [
                'name'     => 'Default {$studly}',
                'email'    => '{$guardName}@example.com',
                'password' => Hash::make('Password@123'),
                'gender'   => 'male',
                'status'   => 'active',
                'phone'    => '0000000000',
            ]
        );
    }
}
PHP;

        File::ensureDirectoryExists(database_path('seeders'));
        File::put(database_path("seeders/{$seederClass}.php"), $content);
    }

    // ── Auth Config ────────────────────────────────────────────────────────

    private function updateAuthConfig(): void
    {
        $authConfigPath = config_path('auth.php');
        if (!File::exists($authConfigPath)) {
            $this->warn('  ⚠  config/auth.php not found – skipping.');
            return;
        }

        $config = File::get($authConfigPath);

        foreach ($this->guards as $guard) {
            $config = $this->injectGuardEntry($config, $guard);
            $config = $this->injectProviderEntry($config, $guard);
        }

        File::put($authConfigPath, $config);
        $this->line('  ✓ config/auth.php updated.');
    }

    private function injectGuardEntry(string $config, array $guard): string
    {
        $name   = $guard['name'];

        $driver = match (true) {
            $guard['type'] === 'web'        => 'session',
            $guard['driver'] === 'jwt'      => 'jwt',
            $guard['driver'] === 'passport' => 'passport',
            default                         => 'session',
        };

        $provider = Str::plural($name);

        $entry = "        '{$name}' => [\n"
               . "            'driver'   => '{$driver}',\n"
               . "            'provider' => '{$provider}',\n"
               . "        ],\n";

        return $this->injectBeforeArrayClose($config, "'guards'", $entry);
    }

    private function injectProviderEntry(string $config, array $guard): string
    {
        $name     = $guard['name'];
        $studly   = Str::studly($name);
        $provider = Str::plural($name);

        // Build model class as a plain string — avoids any heredoc escape issues
        $modelClass = 'App\\Models\\' . $studly . '::class';

        $entry = "        '{$provider}' => [\n"
               . "            'driver' => 'eloquent',\n"
               . "            'model'  => {$modelClass},\n"
               . "        ],\n";

        return $this->injectBeforeArrayClose($config, "'providers'", $entry);
    }

    /**
     * Find the top-level array identified by $arrayKey (e.g. "'guards'") inside
     * $content and insert $entry just before its closing `],` line.
     *
     * Uses a bracket-depth counter so it always targets the correct closing bracket
     * of the named array, regardless of how many nested arrays are inside it.
     */
    private function injectBeforeArrayClose(string $content, string $arrayKey, string $entry): string
    {
        // Find the position right after `'guards' => [` (or whichever key)
        $pattern = '/' . preg_quote($arrayKey, '/') . '\s*=>\s*\[/';
        if (!preg_match($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
            return $content; // key not found — return unchanged
        }

        // Start scanning from the `[` that opens the array
        $openBracketPos = strpos($content, '[', $matches[0][1] + strlen($matches[0][0]) - 1);
        if ($openBracketPos === false) {
            return $content;
        }

        $depth       = 0;
        $len         = strlen($content);
        $closePos    = -1;
        $inString    = false;
        $stringChar  = '';
        $i           = $openBracketPos;

        while ($i < $len) {
            $char = $content[$i];

            // Track string literals so brackets inside strings are ignored
            if ($inString) {
                if ($char === '\\') {
                    $i += 2; // skip escaped character
                    continue;
                }
                if ($char === $stringChar) {
                    $inString = false;
                }
                $i++;
                continue;
            }

            if ($char === '\'' || $char === '"') {
                $inString   = true;
                $stringChar = $char;
                $i++;
                continue;
            }

            if ($char === '[') {
                $depth++;
            } elseif ($char === ']') {
                $depth--;
                if ($depth === 0) {
                    $closePos = $i;
                    break;
                }
            }

            $i++;
        }

        if ($closePos === -1) {
            return $content; // malformed file — return unchanged
        }

        // Walk backwards from $closePos to find the start of that closing line
        $lineStart = $closePos;
        while ($lineStart > 0 && $content[$lineStart - 1] !== "\n") {
            $lineStart--;
        }

        // Insert the new entry on the line just before the closing `]`
        return substr($content, 0, $lineStart)
             . $entry
             . substr($content, $lineStart);
    }

    /**
     * Like injectBeforeArrayClose() but for PHP class properties of the form:
     *   protected $middlewareAliases = [
     *       ...
     *   ];
     *
     * The property assignment uses `=` not `=>`, so the original helper's
     * regex pattern `'key' => [` never matches it.
     */
    private function injectBeforePropertyArrayClose(string $content, string $propertyName, string $entry): string
    {
        // Match: $middlewareAliases = [   (with optional visibility keyword before it)
        $escaped = preg_quote($propertyName, '/');
        $pattern = '/' . $escaped . '\s*=\s*\[/';

        if (!preg_match($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
            return $content; // property not found — return unchanged
        }

        // Find the opening `[` of the array value
        $openBracketPos = strpos($content, '[', $matches[0][1] + strlen($matches[0][0]) - 1);
        if ($openBracketPos === false) {
            return $content;
        }

        // Walk forward with bracket-depth counter (same logic as injectBeforeArrayClose)
        $depth      = 0;
        $len        = strlen($content);
        $closePos   = -1;
        $inString   = false;
        $stringChar = '';
        $i          = $openBracketPos;

        while ($i < $len) {
            $char = $content[$i];

            if ($inString) {
                if ($char === '\\') { $i += 2; continue; }
                if ($char === $stringChar) { $inString = false; }
                $i++;
                continue;
            }

            if ($char === '\'' || $char === '"') {
                $inString   = true;
                $stringChar = $char;
                $i++;
                continue;
            }

            if ($char === '[') {
                $depth++;
            } elseif ($char === ']') {
                $depth--;
                if ($depth === 0) { $closePos = $i; break; }
            }

            $i++;
        }

        if ($closePos === -1) {
            return $content;
        }

        // Walk back to the start of the closing `];` line
        $lineStart = $closePos;
        while ($lineStart > 0 && $content[$lineStart - 1] !== "\n") {
            $lineStart--;
        }

        return substr($content, 0, $lineStart)
             . $entry
             . substr($content, $lineStart);
    }

    // ── Route Registration ─────────────────────────────────────────────────

    private function registerRoutes(int $laravelVersion): void
    {
        if ($laravelVersion >= 11) {
            $this->registerRoutesLaravel11();
        } else {
            $this->registerRoutesLaravel10();
        }
    }

    private function registerRoutesLaravel11(): void
    {
        $bootstrapApp = base_path('bootstrap/app.php');
        if (!File::exists($bootstrapApp)) {
            $this->warn('  ⚠  bootstrap/app.php not found – skipping route registration.');
            return;
        }

        $content = File::get($bootstrapApp);

        // ── Build the route lines to inject ───────────────────────────────
        $routeLines = '';
        foreach ($this->guards as $guard) {
            $name = $guard['name'];
            if ($guard['type'] === 'web') {
                $routeLines .= <<<PHP

        Route::middleware('web')
            ->prefix('{$name}')
            ->name('{$name}.')
            ->group(base_path('routes/{$name}.php'));

PHP;
            } else {
                $routeLines .= <<<PHP

        Route::middleware('api')
            ->group(base_path('routes/{$name}.php'));

PHP;
            }
        }

        // Ensure Route facade is imported
        if (!str_contains($content, 'use Illuminate\Support\Facades\Route;')) {
            $content = preg_replace('/^(<\?php\s*)/m', "$1\nuse Illuminate\\Support\\Facades\\Route;\n", $content, 1);
        }

        // ── Case 1: ->withRouting( already exists ────────────────────────
        // Laravel 11/12 default: ->withRouting(web: ..., commands: ...)
        // We need to append a `then:` callback (or extend an existing one).
        if (str_contains($content, '->withRouting(')) {

            // Sub-case A: there is already a `then:` callback — append inside it
            if (preg_match('/->withRouting\([^)]*then\s*:/s', $content)) {
                $content = preg_replace(
                    '/(->withRouting\(.*?then\s*:\s*function\s*\(\s*\)\s*\{)(.*?)(\})/s',
                    "$1$2{$routeLines}        $3",
                    $content
                );
            } else {
                // Sub-case B: ->withRouting(...) exists but has no `then:` yet.
                // Use a callback so we can rtrim the existing args before appending `then:`,
                // preventing a stray double-comma when the last existing arg already ends with one.
                $routeLinesRef = $routeLines;
                $content = preg_replace_callback(
                    '/(->withRouting\()(.*?)(\))/s',
                    function (array $m) use ($routeLinesRef): string {
                        $existingArgs = rtrim($m[2]);
                        // Ensure exactly one trailing comma before `then:`
                        if (!str_ends_with($existingArgs, ',')) {
                            $existingArgs .= ',';
                        }
                        return $m[1] . $existingArgs
                            . "\n        then: function (): void {" . $routeLinesRef . "        }"
                            . $m[3];
                    },
                    $content
                );
            }

        } else {
            // ── Case 2: no ->withRouting() at all ────────────────────────
            // Insert ->withRouting(then: ...) before ->withMiddleware( or ->withExceptions(
            $withRoutingBlock = <<<PHP

    ->withRouting(
        then: function (): void {{$routeLines}        },
    )
PHP;
            if (str_contains($content, '->withMiddleware(')) {
                $content = str_replace('->withMiddleware(', $withRoutingBlock . "\n    ->withMiddleware(", $content);
            } elseif (str_contains($content, '->withExceptions(')) {
                $content = str_replace('->withExceptions(', $withRoutingBlock . "\n    ->withExceptions(", $content);
            } else {
                // Last resort: append before the final semicolon of the chain
                $content = preg_replace('/(\s*;?\s*)$/', $withRoutingBlock . "\n;", $content);
            }
        }

        File::put($bootstrapApp, $content);
        $this->line('  ✓ bootstrap/app.php routes updated (Laravel 11+).');
    }

    private function registerRoutesLaravel10(): void
    {
        $providerPath = app_path('Providers/RouteServiceProvider.php');
        if (!File::exists($providerPath)) {
            $this->warn('  ⚠  RouteServiceProvider.php not found – skipping route registration.');
            return;
        }

        $content = File::get($providerPath);

        $lines = '';
        foreach ($this->guards as $guard) {
            $name = $guard['name'];
            if ($guard['type'] === 'web') {
                $lines .= <<<PHP

            Route::middleware('web')
                ->prefix('{$name}')
                ->name('{$name}.')
                ->group(base_path('routes/{$name}.php'));

PHP;
            } else {
                $lines .= <<<PHP

            Route::middleware('api')
                ->group(base_path('routes/{$name}.php'));

PHP;
            }
        }

        // Append into the boot() method
        $content = preg_replace(
            '/(public function boot\(\).*?\{)/s',
            "$1\n        // ── Bro Multi Guard Routes ──\n{$lines}",
            $content,
            1
        );

        File::put($providerPath, $content);
        $this->line('  ✓ RouteServiceProvider.php routes updated (Laravel 10).');
    }

    // ── Middleware Registration ─────────────────────────────────────────────

    private function registerMiddleware(int $laravelVersion): void
    {
        if ($laravelVersion >= 11) {
            $this->registerMiddlewareLaravel11();
        } else {
            $this->registerMiddlewareLaravel10();
        }
    }

    private function registerMiddlewareLaravel11(): void
    {
        $bootstrapApp = base_path('bootstrap/app.php');
        if (!File::exists($bootstrapApp)) {
            return;
        }

        $content = File::get($bootstrapApp);
        $aliases = '';

        foreach ($this->guards as $guard) {
            $name      = $guard['name'];
            $className = Str::studly($name) . 'AuthMiddleware';
            $aliases  .= "            '{$name}.auth' => {$className}::class,\n";
        }

        // ── Add use statements at the top of the file ─────────────────────
        foreach ($this->guards as $guard) {
            $className = Str::studly($guard['name']) . 'AuthMiddleware';
            $useStmt   = "use App\\Http\\Middleware\\{$className};";
            if (!str_contains($content, $useStmt)) {
                // Insert after the opening <?php tag
                $content = preg_replace('/^(<\?php\s*)/m', "$1\n{$useStmt}\n", $content, 1);
            }
        }

        // ── Inject alias entries ───────────────────────────────────────────

        // Case 1: ->withMiddleware() already exists and has ->alias([...]) inside
        if (str_contains($content, '->withMiddleware(') && str_contains($content, '$middleware->alias(')) {
            $content = preg_replace(
                '/(\$middleware->alias\(\[)(.*?)(\]\);)/s',
                "$1$2{$aliases}$3",
                $content
            );

        // Case 2: ->withMiddleware() exists but has no ->alias() yet — add it
        } elseif (str_contains($content, '->withMiddleware(')) {
            $content = preg_replace(
                '/(->withMiddleware\(function\s*\(.*?\)\s*(?::\s*void\s*)?\{)(.*?)(\}\))/s',
                "$1$2\n        \$middleware->alias([\n{$aliases}        ]);\n    $3",
                $content
            );

        // Case 3: no ->withMiddleware() at all — insert one before ->withExceptions( or at end of chain
        } else {
            $withMiddlewareBlock = <<<PHP

    ->withMiddleware(function (Middleware \$middleware): void {
        \$middleware->alias([
{$aliases}        ]);
    })
PHP;
            // Add the Middleware import if missing
            if (!str_contains($content, 'use Illuminate\Foundation\Configuration\Middleware;')) {
                $content = preg_replace('/^(<\?php\s*)/m', "$1\nuse Illuminate\\Foundation\\Configuration\\Middleware;\n", $content, 1);
            }

            if (str_contains($content, '->withExceptions(')) {
                $content = str_replace('->withExceptions(', $withMiddlewareBlock . "\n    ->withExceptions(", $content);
            } else {
                $content = preg_replace('/(\s*;?\s*)$/', $withMiddlewareBlock . "\n;", $content);
            }
        }

        File::put($bootstrapApp, $content);
        $this->line('  ✓ bootstrap/app.php middleware aliases added (Laravel 11+).');
    }

    private function registerMiddlewareLaravel10(): void
    {
        $kernelPath = app_path('Http/Kernel.php');
        if (!File::exists($kernelPath)) {
            $this->warn('  ⚠  Http/Kernel.php not found – skipping middleware registration.');
            return;
        }

        $content = File::get($kernelPath);

        foreach ($this->guards as $guard) {
            $name      = $guard['name'];
            $className = Str::studly($name) . 'AuthMiddleware';
            $useStmt   = "use App\\Http\\Middleware\\{$className};";
            $alias     = "        '{$name}.auth' => {$className}::class,";

            // ── Add use statement after the namespace declaration ──────────
            // Must come AFTER `namespace App\Http;` — never before it.
            if (!str_contains($content, $useStmt)) {
                $content = preg_replace(
                    '/(namespace\s+[^;]+;\s*\n)/m',
                    "$1{$useStmt}\n",
                    $content,
                    1
                );
            }

            // ── Inject alias into $middlewareAliases ──────────────────────
            // Laravel 10 Kernel uses a class property: protected $middlewareAliases = [...]
            // This is NOT an array key (no `=>`) so injectBeforeArrayClose() can't find it.
            // Use a dedicated helper that locates `$middlewareAliases = [` instead.
            if (!str_contains($content, "'{$name}.auth'")) {
                $content = $this->injectBeforePropertyArrayClose(
                    $content,
                    '$middlewareAliases',
                    $alias . "\n"
                );
            }
        }

        File::put($kernelPath, $content);
        $this->line('  ✓ Http/Kernel.php middleware aliases added (Laravel 10).');
    }

    // ── DatabaseSeeder ─────────────────────────────────────────────────────

    private function registerSeederInDatabaseSeeder(): void
    {
        $seederPath = database_path('seeders/DatabaseSeeder.php');
        if (!File::exists($seederPath)) {
            return;
        }

        $content = File::get($seederPath);

        $calls = '';
        foreach ($this->guards as $guard) {
            $seederClass = Str::studly($guard['name']) . 'Seeder';
            if (!str_contains($content, $seederClass)) {
                $calls .= "        \$this->call({$seederClass}::class);\n";
            }
        }

        if ($calls) {
            $content = preg_replace(
                '/(public function run\(\).*?\{)/s',
                "$1\n{$calls}",
                $content,
                1
            );
            File::put($seederPath, $content);
        }

        $this->line('  ✓ DatabaseSeeder.php updated.');
    }

    // ── CSS Asset ─────────────────────────────────────────────────────────

    private function publishCssAsset(): void
    {
        $cssDir  = public_path('css');
        $cssPath = "{$cssDir}/style.css";

        File::ensureDirectoryExists($cssDir);

        if (!File::exists($cssPath)) {
            $stub = __DIR__ . '/../../stubs/css/style.css';
            if (File::exists($stub)) {
                File::copy($stub, $cssPath);
                $this->line('  ✓ public/css/style.css published.');
            }
        } else {
            $this->line('  ℹ  public/css/style.css already exists – skipped.');
        }
    }
}
