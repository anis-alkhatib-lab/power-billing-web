<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SQLite3;
use Throwable;
use ZipArchive;

class LocalBackup
{
    public function directory(): string
    {
        $directory = config('billing.backup_directory', storage_path('app/private/backups'));
        File::ensureDirectoryExists($directory);

        return $directory;
    }

    public function create(): string
    {
        $base = $this->directory().'/power-billing-'.Str::uuid();
        $snapshot = $base.'.sqlite';
        $pending = $base.'.zip.tmp';
        try {
            $source = $this->open($this->databasePath(), SQLITE3_OPEN_READONLY);
            try {
                $target = $this->open($snapshot);
                try {
                    if (! $source->backup($target)) {
                        throw new \RuntimeException('SQLite backup failed.');
                    }
                    $this->verifyIntegrity($target);
                } finally {
                    $target->close();
                }
            } finally {
                $source->close();
            }

            $zip = new ZipArchive;
            if ($zip->open($pending, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new \RuntimeException('Cannot create backup archive.');
            }
            $manifest = ['application' => 'power-billing', 'format' => 1, 'created_at' => now()->toIso8601String(), 'sha256' => $this->checksum($snapshot), 'key_fingerprint' => hash('sha256', config('app.key'))];
            try {
                $added = $zip->addFile($snapshot, 'database.sqlite') && $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
            } finally {
                $closed = $zip->close();
            }
            if (! $added || ! $closed || ! File::move($pending, $base.'.zip')) {
                throw new \RuntimeException('Cannot finish backup archive.');
            }
        } finally {
            File::delete([$snapshot, $pending]);
        }

        return $base.'.zip';
    }

    /** @return array{path: string, hash: string, created_at: string, customers: int, invoices: int, payments: int} */
    public function inspect(string $archive): array
    {
        $zip = new ZipArchive;
        $directory = $this->directory();
        foreach (File::files($directory) as $file) {
            if (preg_match('/^restore-[a-f0-9-]{36}\.sqlite$/D', $file->getFilename()) && $file->getMTime() < now()->subHour()->timestamp) {
                File::delete($file->getPathname());
            }
        }
        $path = $directory.'/restore-'.Str::uuid().'.sqlite';
        try {
            if ($zip->open($archive, ZipArchive::RDONLY) !== true || $zip->numFiles !== 2) {
                throw new \RuntimeException('Invalid archive.');
            }
            $stat = $zip->statName('database.sqlite');
            $manifestStat = $zip->statName('manifest.json');
            if (! $stat || $stat['size'] > 250 * 1024 * 1024 || ! $manifestStat || $manifestStat['size'] > 8192) {
                throw new \RuntimeException('Invalid backup size.');
            }
            $manifest = json_decode($zip->getFromName('manifest.json') ?: '', true, flags: JSON_THROW_ON_ERROR);
            if (($manifest['application'] ?? null) !== 'power-billing' || ($manifest['format'] ?? null) !== 1 || ($manifest['key_fingerprint'] ?? null) !== hash('sha256', config('app.key'))) {
                throw new \RuntimeException('Incompatible backup.');
            }
            $input = $zip->getStream('database.sqlite');
            if ($input === false) {
                throw new \RuntimeException('Cannot extract backup.');
            }
            try {
                $output = fopen($path, 'xb');
                if ($output === false) {
                    throw new \RuntimeException('Cannot stage backup.');
                }
                try {
                    if (stream_copy_to_stream($input, $output, $stat['size'] + 1) !== $stat['size']) {
                        throw new \RuntimeException('Incomplete backup.');
                    }
                } finally {
                    fclose($output);
                }
            } finally {
                fclose($input);
            }
            $zip->close();
            if (! hash_equals($manifest['sha256'] ?? '', $this->checksum($path))) {
                throw new \RuntimeException('Backup checksum mismatch.');
            }
            $staged = $this->open($path, SQLITE3_OPEN_READONLY);
            try {
                $this->validate($staged);

                return ['path' => $path, 'hash' => $this->checksum($path), 'created_at' => (string) $manifest['created_at'], 'customers' => (int) $staged->querySingle('SELECT COUNT(*) FROM customers'), 'invoices' => (int) $staged->querySingle('SELECT COUNT(*) FROM invoices'), 'payments' => (int) $staged->querySingle('SELECT COUNT(*) FROM payments')];
            } finally {
                $staged->close();
            }
        } catch (Throwable $exception) {
            File::delete($path);
            report($exception);
            throw ValidationException::withMessages(['backup' => __('ui.The backup is damaged or incompatible with this installation and schema.')]);
        }
    }

    /** The workspace middleware holds an exclusive lock across the complete restore request. */
    public function restore(string $path, string $hash, User $actor): string
    {
        if (! is_file($path) || ! hash_equals($hash, $this->checksum($path))) {
            throw ValidationException::withMessages(['backup' => __('ui.The staged backup changed. Upload it again.')]);
        }
        $source = $this->open($path);
        try {
            $this->validate($source);
            $recovery = $this->create();
            $source->exec('DELETE FROM sessions');
            $source->exec('UPDATE users SET remember_token = NULL');
            $source->exec('DELETE FROM cache');
            $source->exec('DELETE FROM cache_locks');
            $statement = $source->prepare('INSERT INTO audit_events (user_id,actor_name,action,record_type,record_id,result,reason,details,created_at) VALUES (NULL,:actor,:action,:type,1,:result,:reason,:details,:created)');
            if ($statement === false) {
                throw new \RuntimeException('Cannot prepare restore audit.');
            }
            foreach (['actor' => $actor->name, 'action' => 'backup.restored', 'type' => 'workspace', 'result' => 'success', 'reason' => 'Owner confirmed restore', 'details' => json_encode(['previous_actor_id' => $actor->id, 'recovery_backup' => basename($recovery)], JSON_THROW_ON_ERROR), 'created' => now()->toDateTimeString()] as $key => $value) {
                $statement->bindValue(':'.$key, $value, SQLITE3_TEXT);
            }
            $result = $statement->execute();
            if ($result === false) {
                throw new \RuntimeException('Cannot record restore audit.');
            }
            $result->finalize();
            $statement->close();
            $this->verifyIntegrity($source);
            $databasePath = $this->databasePath();
            DB::purge();
            $destination = $this->open($databasePath);
            try {
                /** SQLite's backup API replaces the destination in one write transaction, including WAL databases. */
                if (! $source->backup($destination)) {
                    throw new \RuntimeException('Restore could not acquire the database.');
                }
                $this->verifyIntegrity($destination);
            } finally {
                $destination->close();
            }
        } finally {
            $source->close();
        }
        File::delete($path);

        return $recovery;
    }

    private function checksum(string $path): string
    {
        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            throw new \RuntimeException('Cannot read backup checksum.');
        }

        return $hash;
    }

    private function databasePath(): string
    {
        $connection = DB::connection();
        $path = $connection->getDatabaseName();
        if ($connection->getDriverName() !== 'sqlite' || $path === ':memory:') {
            throw new \RuntimeException('Backups require a persistent SQLite database.');
        }

        return $path;
    }

    private function open(string $path, int $flags = SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE): SQLite3
    {
        $db = new SQLite3($path, $flags);
        $db->enableExceptions(true);
        $db->busyTimeout(5000);
        $db->exec('PRAGMA trusted_schema=OFF');

        return $db;
    }

    private function verifyIntegrity(SQLite3 $db): void
    {
        if ($db->querySingle('PRAGMA integrity_check') !== 'ok' || $db->querySingle('PRAGMA foreign_key_check') !== null) {
            throw new \RuntimeException('Database integrity check failed.');
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function schema(SQLite3 $db): array
    {
        $query = $db->query("SELECT type,name,tbl_name,sql FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY type,name");
        if ($query === false) {
            throw new \RuntimeException('Cannot inspect schema.');
        }
        $rows = [];
        while ($row = $query->fetchArray(SQLITE3_ASSOC)) {
            $rows[] = $row;
        }
        $query->finalize();

        return $rows;
    }

    private function validate(SQLite3 $db): void
    {
        $this->verifyIntegrity($db);
        $live = $this->open($this->databasePath(), SQLITE3_OPEN_READONLY);
        try {
            if ($this->schema($db) !== $this->schema($live)) {
                throw new \RuntimeException('Backup schema does not match.');
            }
        } finally {
            $live->close();
        }
        if ((int) $db->querySingle("SELECT COUNT(*) FROM users WHERE role='owner' AND is_active=1") < 1 || (int) $db->querySingle('SELECT COUNT(*) FROM business_settings WHERE id=1') !== 1) {
            throw new \RuntimeException('Backup has no active owner or settings.');
        }
        if ((int) $db->querySingle("SELECT COUNT(*) FROM invoices WHERE total_minor<0 OR status NOT IN ('draft','issued','void')") > 0 || (int) $db->querySingle('SELECT COUNT(*) FROM payments WHERE amount_minor<=0 OR syp_minor<=0') > 0) {
            throw new \RuntimeException('Invalid financial records.');
        }
        if ((int) $db->querySingle('SELECT COUNT(*) FROM payment_allocations a JOIN invoices i ON i.id=a.invoice_id JOIN payments p ON p.id=a.payment_id WHERE a.amount_minor<=0 OR i.customer_id<>p.customer_id') > 0) {
            throw new \RuntimeException('Invalid allocations.');
        }
        if ((int) $db->querySingle('SELECT COUNT(*) FROM payments p WHERE (SELECT COALESCE(SUM(a.amount_minor),0) FROM payment_allocations a WHERE a.payment_id=p.id)>p.syp_minor') > 0) {
            throw new \RuntimeException('Allocations exceed payment amount.');
        }
        if ((int) $db->querySingle("SELECT COUNT(*) FROM invoices i WHERE (SELECT COALESCE(SUM(a.amount_minor),0) FROM payment_allocations a WHERE a.invoice_id=i.id AND NOT EXISTS (SELECT 1 FROM payment_reversals r WHERE r.payment_id=a.payment_id))>CASE WHEN i.status='issued' THEN i.total_minor ELSE 0 END") > 0) {
            throw new \RuntimeException('Active allocations exceed issued invoice amount.');
        }
    }
}
