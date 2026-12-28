<?php

namespace Tests\Unit\Utilities;

use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The Persian interface has no missing strings and no text that is only English. */
class PersianTextTest extends TestCase
{
    /** Names and formats that stay in Latin letters. */
    protected const LATIN = ['OFX', 'MT940', 'API', 'MCP', 'SMTP', 'Sendmail', 'Claude Code', 'YOUR_API_KEY', 'custom-message'];

    public static function directories(): array
    {
        $root = dirname(__DIR__, 3);
        $directories = [$root . '/resources/lang'];

        foreach (['BankTransfer', 'Cheques', 'InvoiceNumbers', 'SmsNotifications'] as $module) {
            $directories[] = $root . '/modules/' . $module . '/Resources/lang';
        }

        return array_combine($directories, array_map(fn ($directory) => [$directory], $directories));
    }

    #[DataProvider('directories')]
    public function testEveryStringIsInPersian(string $directory): void
    {
        $wrong = [];

        foreach (glob($directory . '/en-GB/*.php') as $file) {
            $name = basename($file, '.php');
            $persian = is_file($directory . '/fa-IR/' . $name . '.php') ? Arr::dot(include $directory . '/fa-IR/' . $name . '.php') : [];

            foreach (Arr::dot(include $file) as $key => $english) {
                if (! is_string($english) || $english === '') {
                    continue;
                }

                $text = $persian[$key] ?? null;

                // Placeholders and markup are not text.
                $words = trim(preg_replace(['/:[a-zA-Z_]+/', '/<[^>]*>/', '/\{[^}]*\}/', '/&\w+;/', '~https?://\S+~'], ' ', (string) $text));

                if ($text === null || (preg_match('/[A-Za-z]{2,}/', $words) && ! preg_match('/\p{Arabic}/u', $words) && ! in_array($words, self::LATIN, true))) {
                    $wrong[] = $name . '.' . $key . ' = ' . ($text ?? '(missing)');
                }
            }
        }

        $this->assertSame([], $wrong);
    }

    public function testValidationMessagesNameTheFieldInPersian(): void
    {
        app()->setLocale('fa-IR');

        $errors = validator(['items' => [[]]], ['amount' => 'required', 'items.*.price' => 'required', 'currency_code' => 'required'])->errors()->all();

        foreach ($errors as $error) {
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', $error);
        }

        $this->assertStringContainsString('مبلغ', $errors[0]);
    }
}
