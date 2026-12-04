<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Database;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Jasontorres\CloudView\Exceptions\CloudViewException;
use Throwable;

class ConnectionManager
{
    public const NAME = 'cloudview';

    private const SESSION_KEY = 'cloudview.connection';

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function establish(array $input): array
    {
        $input = $this->normalize($input);

        if ($this->flag($input, 'use_application_connection')) {
            if (! config('cloudview.allow_application_connection')) {
                throw new CloudViewException('Using the application database connection is disabled.', 403);
            }

            $this->connectApplication();
            $this->remember(['mode' => 'application']);

            return $this->summary();
        }

        if ($this->flag($input, 'use_preset')) {
            if (! config('cloudview.preset.enabled')) {
                throw new CloudViewException('The server database preset is disabled.', 403);
            }

            $preset = $this->presetConfig();
            $this->open($preset);
            $this->remember(['mode' => 'custom'] + $preset);

            return $this->summary();
        }

        $validated = Validator::make($input, $this->rules($input))->validate();
        $config = $this->driverConfig($validated);
        $this->open($config);
        $this->remember(['mode' => 'custom'] + $config);

        return $this->summary();
    }

    public function disconnect(): void
    {
        session()->forget(self::SESSION_KEY);
        $this->drop(self::NAME);
    }

    public function connectionName(): string
    {
        $stored = session(self::SESSION_KEY);

        if (! is_string($stored) || $stored === '') {
            throw new CloudViewException('No database connection is configured.', 409);
        }

        try {
            $data = json_decode(Crypt::decryptString($stored), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            session()->forget(self::SESSION_KEY);

            throw new CloudViewException('The saved connection could not be read. Connect again.', 409);
        }

        if (! is_array($data)) {
            session()->forget(self::SESSION_KEY);

            throw new CloudViewException('The saved connection could not be read. Connect again.', 409);
        }

        if (($data['mode'] ?? '') === 'application') {
            if (! config('cloudview.allow_application_connection')) {
                session()->forget(self::SESSION_KEY);

                throw new CloudViewException('Using the application database connection is disabled.', 403);
            }

            $this->connectApplication();

            return self::NAME;
        }

        $this->open($data);

        return self::NAME;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $config = config('database.connections.'.self::NAME, []);
        $driver = is_array($config) ? ($config['driver'] ?? null) : null;
        $database = is_array($config) ? ($config['database'] ?? null) : null;

        return [
            'driver' => $driver,
            'host' => $driver === 'sqlite' ? null : (is_array($config) ? ($config['host'] ?? null) : null),
            'port' => $driver === 'sqlite' ? null : (is_array($config) ? ($config['port'] ?? null) : null),
            'database' => $driver === 'sqlite' ? basename((string) $database) : $database,
            'username' => $driver === 'sqlite' ? null : (is_array($config) ? ($config['username'] ?? null) : null),
            'read_only' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalize(array $input): array
    {
        $map = [
            'db_connection' => 'driver',
            'db_host' => 'host',
            'db_port' => 'port',
            'db_database' => 'database',
            'db_username' => 'username',
            'db_password' => 'password',
        ];

        foreach ($map as $from => $to) {
            $current = $input[$to] ?? null;
            $legacy = $input[$from] ?? null;

            if (($current === null || $current === '') && $legacy !== null && $legacy !== '') {
                $input[$to] = $legacy;
            }
        }

        if (array_key_exists('port', $input) && $input['port'] === '') {
            $input['port'] = null;
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function flag(array $input, string $key): bool
    {
        $value = $input[$key] ?? false;

        return $value === true || $value === 1 || $value === '1';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function rules(array $input): array
    {
        $sqlite = ($input['driver'] ?? null) === 'sqlite';

        return [
            'driver' => ['required', 'in:mysql,pgsql,sqlite,sqlsrv'],
            'host' => [$sqlite ? 'nullable' : 'required', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'database' => ['required', 'string', 'max:1024'],
            'username' => [$sqlite ? 'nullable' : 'required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:1024'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function driverConfig(array $validated): array
    {
        $driver = (string) $validated['driver'];
        $database = (string) $validated['database'];

        if ($driver === 'sqlite' && $database === ':memory:') {
            throw new CloudViewException(
                'Provide a SQLite file path on the server. In-memory databases are not shared with the application.',
                422
            );
        }

        return [
            'driver' => $driver,
            'host' => $driver === 'sqlite' ? null : ($validated['host'] ?? null),
            'port' => $driver === 'sqlite' ? null : ($validated['port'] ?? $this->defaultPort($driver)),
            'database' => $database,
            'username' => $driver === 'sqlite' ? null : ($validated['username'] ?? null),
            'password' => $validated['password'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presetConfig(): array
    {
        $preset = config('cloudview.preset', []);
        $preset = is_array($preset) ? $preset : [];
        unset($preset['enabled']);

        $config = $this->driverConfig([
            'driver' => $preset['driver'] ?? '',
            'host' => $preset['host'] ?? null,
            'port' => $preset['port'] ?? null,
            'database' => $preset['database'] ?? '',
            'username' => $preset['username'] ?? null,
            'password' => $preset['password'] ?? null,
        ]);

        Validator::make($config, $this->rules($config))->validate();

        return $this->driverConfig($config);
    }

    private function connectApplication(): void
    {
        $defaultName = (string) config('database.default');

        if ($defaultName === '' || $defaultName === self::NAME) {
            throw new CloudViewException('The application database connection is not configured.', 422);
        }

        $source = config('database.connections.'.$defaultName);

        if (! is_array($source) || empty($source['driver'])) {
            throw new CloudViewException('The application database connection is not configured.', 422);
        }

        if (($source['driver'] ?? null) === 'sqlite' && ($source['database'] ?? null) === ':memory:') {
            throw new CloudViewException(
                'In-memory SQLite cannot be opened on a separate connection. Use a SQLite file path.',
                422
            );
        }

        unset($source['name']);
        $this->openRaw($source);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function open(array $config): void
    {
        $this->openRaw($this->toLaravelConfig($config));
    }

    /**
     * @param  array<string, mixed>  $laravelConfig
     */
    private function openRaw(array $laravelConfig): void
    {
        $previousDefault = DB::getDefaultConnection();
        config(['database.connections.'.self::NAME => $laravelConfig]);

        try {
            DB::purge(self::NAME);
            $connection = DB::connection(self::NAME);
            $connection->getPdo();
            $this->enforceReadOnly($connection);
        } catch (CloudViewException $e) {
            $this->drop(self::NAME);

            throw $e;
        } catch (Throwable $e) {
            $this->drop(self::NAME);
            $this->logFailure($laravelConfig, $e);

            throw new CloudViewException('Could not connect with the supplied credentials.', 422);
        } finally {
            if (DB::getDefaultConnection() !== $previousDefault) {
                DB::setDefaultConnection($previousDefault);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function toLaravelConfig(array $config): array
    {
        $driver = (string) ($config['driver'] ?? '');
        $base = [
            'driver' => $driver,
            'database' => $config['database'] ?? null,
            'prefix' => '',
            'prefix_indexes' => true,
        ];

        if ($driver === 'sqlite') {
            $base['foreign_key_constraints'] = true;

            return $base;
        }

        $base['host'] = $config['host'] ?? '127.0.0.1';
        $base['port'] = (string) ($config['port'] ?: $this->defaultPort($driver));
        $base['username'] = $config['username'] ?? null;
        $base['password'] = $config['password'] ?? null;

        if ($driver === 'mysql') {
            $base['charset'] = 'utf8mb4';
            $base['collation'] = 'utf8mb4_unicode_ci';
            $base['strict'] = true;
            $base['engine'] = null;
        }

        if ($driver === 'pgsql') {
            $base['charset'] = 'utf8';
            $base['search_path'] = $this->pgsqlSchema();
            $base['sslmode'] = (string) config('cloudview.pgsql_sslmode', 'require');
        }

        if ($driver === 'sqlsrv') {
            $base['charset'] = 'utf8';
            $base['encrypt'] = (string) config('cloudview.sqlsrv_encrypt', 'yes');
            $base['trust_server_certificate'] = (string) config('cloudview.sqlsrv_trust_server_certificate', 'false');
        }

        return $base;
    }

    private function enforceReadOnly(Connection $connection): void
    {
        try {
            match ($connection->getDriverName()) {
                'sqlite' => $connection->getPdo()->exec('PRAGMA query_only = ON'),
                'pgsql' => $connection->statement('SET default_transaction_read_only = on'),
                'mysql' => $connection->statement('SET SESSION transaction_read_only = 1'),
                default => null,
            };
        } catch (Throwable $e) {
            Log::warning('CloudView could not enforce a read-only database session.', [
                'driver' => $connection->getDriverName(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function remember(array $payload): void
    {
        session()->put(self::SESSION_KEY, Crypt::encryptString(
            json_encode($payload, JSON_THROW_ON_ERROR)
        ));
    }

    private function drop(string $name): void
    {
        DB::purge($name);

        $connections = config('database.connections', []);

        if (is_array($connections) && array_key_exists($name, $connections)) {
            unset($connections[$name]);
            config(['database.connections' => $connections]);
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function logFailure(array $config, Throwable $e): void
    {
        $message = $e->getMessage();
        $password = (string) ($config['password'] ?? '');

        if ($password !== '') {
            $message = str_replace($password, '[redacted]', $message);
        }

        Log::warning('CloudView could not open a database connection.', [
            'driver' => $config['driver'] ?? null,
            'host' => $config['host'] ?? null,
            'error' => $message,
        ]);
    }

    private function defaultPort(string $driver): ?string
    {
        return match ($driver) {
            'mysql' => '3306',
            'pgsql' => '5432',
            'sqlsrv' => '1433',
            default => null,
        };
    }

    private function pgsqlSchema(): string
    {
        $schema = (string) config('cloudview.pgsql_schema', 'public');

        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $schema) === 1 ? $schema : 'public';
    }
}
