<?php

namespace App\Http\Controllers\Install;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class InstallController extends Controller
{
    public function welcome()
    {
        return view('install.welcome');
    }

    public function requirements()
    {
        $requirements = [
            'php' => version_compare(PHP_VERSION, '8.1.0', '>='),
            'bcmath' => extension_loaded('bcmath'),
            'ctype' => extension_loaded('ctype'),
            'json' => extension_loaded('json'),
            'mbstring' => extension_loaded('mbstring'),
            'openssl' => extension_loaded('openssl'),
            'pdo' => extension_loaded('pdo'),
            'tokenizer' => extension_loaded('tokenizer'),
            'xml' => extension_loaded('xml'),
            'gd' => extension_loaded('gd'),
            'fileinfo' => extension_loaded('fileinfo'),
        ];

        $allPassed = !in_array(false, $requirements);

        return view('install.requirements', compact('requirements', 'allPassed'));
    }

    public function permissions()
    {
        $permissions = [
            'storage/framework/' => is_writable(storage_path('framework')),
            'storage/logs/' => is_writable(storage_path('logs')),
            'bootstrap/cache/' => is_writable(base_path('bootstrap/cache')),
            '.env' => is_writable(base_path('.env')),
        ];

        $allPassed = !in_array(false, $permissions);

        return view('install.permissions', compact('permissions', 'allPassed'));
    }

    public function environment()
    {
        return view('install.environment');
    }

    public function saveEnvironment(Request $request)
    {
        $request->validate([
            'app_name' => 'required',
            'app_url' => 'required|url',
            'db_host' => 'required',
            'db_port' => 'required',
            'db_name' => 'required',
            'db_username' => 'required',
            'db_password' => 'nullable',
        ]);

        try {
            // Test database connection
            config([
                'database.connections.mysql.host' => $request->db_host,
                'database.connections.mysql.port' => $request->db_port,
                'database.connections.mysql.database' => $request->db_name,
                'database.connections.mysql.username' => $request->db_username,
                'database.connections.mysql.password' => $request->db_password,
            ]);

            DB::connection()->getPdo();

            // Save to .env file
            $this->updateEnvFile([
                'APP_NAME' => $request->app_name,
                'APP_URL' => $request->app_url,
                'DB_HOST' => $request->db_host,
                'DB_PORT' => $request->db_port,
                'DB_DATABASE' => $request->db_name,
                'DB_USERNAME' => $request->db_username,
                'DB_PASSWORD' => $request->db_password,
            ]);

            return redirect()->route('install.database');

        } catch (\Exception $e) {
            return back()->withErrors(['db_error' => 'Database connection failed: ' . $e->getMessage()]);
        }
    }

    public function database()
    {
        return view('install.database');
    }

    public function setupDatabase()
    {
        try {
            // Run migrations
            Artisan::call('migrate', ['--force' => true]);
            
            // Create storage link
            Artisan::call('storage:link');

            return redirect()->route('install.license');

        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Database setup failed: ' . $e->getMessage()]);
        }
    }

    public function license()
    {
        return view('install.license');
    }

    public function verifyLicense(Request $request)
    {
        $request->validate([
            'license_key' => 'required',
            'purchase_code' => 'required',
        ]);

        // Verify license from your server
        $verified = $this->verifyLicenseKey($request->license_key, $request->purchase_code);

        if ($verified) {
            // Save license info
            $this->updateEnvFile([
                'LICENSE_KEY' => $request->license_key,
                'PURCHASE_CODE' => $request->purchase_code,
            ]);

            return redirect()->route('install.admin');
        }

        return back()->withErrors(['license' => 'Invalid license key or purchase code']);
    }

    public function admin()
    {
        return view('install.admin');
    }

    public function createAdmin(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|min:8|confirmed',
        ]);

        try {
            // Create super admin
            User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'role' => 'super_admin',
                'organization_id' => null,
            ]);

            // Mark installation as complete
            File::put(storage_path('installed'), now());

            return redirect()->route('install.complete');

        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Admin creation failed: ' . $e->getMessage()]);
        }
    }

    public function complete()
    {
        return view('install.complete');
    }

    // Helper Methods
    private function updateEnvFile($data)
    {
        $envFile = base_path('.env');
        $content = File::get($envFile);

        foreach ($data as $key => $value) {
            $value = str_replace('"', '\"', $value);
            
            if (preg_match("/^{$key}=/m", $content)) {
                $content = preg_replace("/^{$key}=.*/m", "{$key}=\"{$value}\"", $content);
            } else {
                $content .= "\n{$key}=\"{$value}\"";
            }
        }

        File::put($envFile, $content);
    }

    private function verifyLicenseKey($licenseKey, $purchaseCode)
    {
        // Call your license verification API
        // For now, return true for testing
        // Production me proper API call karni hogi
        
        try {
            // Example API call
            // $response = Http::post('https://yourdomain.com/api/verify-license', [
            //     'license_key' => $licenseKey,
            //     'purchase_code' => $purchaseCode,
            //     'domain' => request()->getHost(),
            // ]);
            
            // return $response->successful();
            
            return true; // Temporary for development
            
        } catch (\Exception $e) {
            return false;
        }
    }
}