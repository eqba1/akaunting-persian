<?php

namespace App\Console\Commands;

use App\Utilities\TwoFactor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Emergency: an administrator lost their authenticator and recovery codes. Removes the TOTP secret and
 * recovery codes of one user, ends their sessions and remembered devices, and records who did it.
 * Nothing secret is printed.
 */
class TwoFactorDisable extends Command
{
    protected $signature = 'security:2fa-disable
                            {--user= : User id or e-mail address}
                            {--force : Do not ask for confirmation (required when not interactive)}
                            {--reason= : Why this was done; stored in the audit log}';

    protected $description = 'Disable two-factor authentication for one user (emergency access recovery)';

    public function handle(TwoFactor $two_factor): int
    {
        $identifier = trim((string) $this->option('user'));

        if ($identifier === '') {
            $this->error('Specify the user: --user=<id-or-email>');

            return self::INVALID;
        }

        $model = user_model_class();
        $user = ctype_digit($identifier) ? $model::find((int) $identifier) : $model::where('email', $identifier)->first();

        if (! $user) {
            $this->error('No user matches "' . $identifier . '".');

            return self::FAILURE;
        }

        $record = $two_factor->record($user);
        $enabled = $two_factor->isEnabled($user);
        $pending = $record && ! empty($record->pending_secret);

        $companies = DB::table('user_companies')
            ->join('companies', 'companies.id', '=', 'user_companies.company_id')
            ->where('user_companies.user_id', $user->id)
            ->pluck('companies.id')
            ->implode(', ');

        $this->table(['Field', 'Value'], [
            ['User id', $user->id],
            ['Name', $user->name],
            ['E-mail', $user->email],
            ['Account enabled', $user->enabled ? 'yes' : 'no'],
            ['Company ids', $companies ?: '-'],
            ['Two-factor', $enabled ? 'enabled since ' . $record->confirmed_at->toDateTimeString() : ($pending ? 'setup started, not confirmed' : 'not enabled')],
            ['Unused recovery codes', $two_factor->remainingRecoveryCodes($user)],
        ]);

        if (! $enabled && ! $pending) {
            $this->info('Two-factor authentication is not enabled for this user. Nothing changed.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            if (! $this->canPrompt()) {
                $this->error('Refusing to continue without confirmation. Re-run with --force.');

                return self::FAILURE;
            }

            if (! $this->confirm('Disable two-factor authentication for ' . $user->email . ' (#' . $user->id . ')?', false)) {
                $this->warn('Aborted. Nothing changed.');

                return self::FAILURE;
            }
        }

        $os_user = function_exists('posix_geteuid') && function_exists('posix_getpwuid')
            ? (posix_getpwuid(posix_geteuid())['name'] ?? get_current_user())
            : get_current_user();

        $result = $two_factor->disable($user, 'cli', 'os-user=' . $os_user . '; reason=' . ((string) $this->option('reason') ?: '-'));

        $this->info(sprintf(
            'Two-factor authentication disabled for %s (#%d). Recovery codes deleted: %d. Sessions and remember-me tokens revoked. Audit event recorded.',
            $user->email,
            $user->id,
            $result['recovery_codes_deleted'],
        ));

        return self::SUCCESS;
    }

    /**
     * Symfony treats a process without --no-interaction as interactive even when STDIN is not a terminal
     * (docker exec -T, cron, CI). Such a run would print the prompt, read EOF, and report "Aborted" — or accept
     * whatever is piped in. A destructive security change must be confirmed at a terminal or forced explicitly.
     */
    protected function canPrompt(): bool
    {
        if (! $this->input->isInteractive()) {
            return false;
        }

        // Artisan's test harness answers prompts itself and has no terminal.
        if ($this->laravel->runningUnitTests()) {
            return true;
        }

        $stream = $this->input instanceof \Symfony\Component\Console\Input\StreamableInputInterface ? $this->input->getStream() : null;

        return @stream_isatty($stream ?? STDIN);
    }
}
