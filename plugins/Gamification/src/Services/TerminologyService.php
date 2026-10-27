<?php

namespace Plugin\Gamification\Services;

/**
 * How Gamification points are named and written, from the tenant's
 * settings (xp_singular / xp_plural / xp_symbol; defaults "XP").
 *
 *   $t->xp()            "XP"      (singular, e.g. "Point")
 *   $t->xpPlural()      "XP"      (plural,   e.g. "Points")
 *   $t->label(1)        singular; any other amount (0, 2, -1…) plural
 *   $t->formatXp(3750)  "3,750 XP"   / "3,750 Points"
 *   $t->formatXp(1)     "1 XP"       / "1 Point"
 *   $t->formatSigned(-250) "−250 XP" / "+500 XP"   (ledger / transaction history)
 *   $t->formatWithSymbol(3750) "3,750 pt" (or "$3,750" for a punctuation symbol);
 *                                falls back to formatXp() without a symbol
 *
 * Only display text uses this. Internal names (xp_total, xp_ledger,
 * xp_reward, event names, CSS classes) keep "xp" whatever the terminology.
 */
final class TerminologyService
{
    private string $singular;
    private string $plural;
    private string $symbol;

    private static ?TerminologyService $current = null;

    public function __construct(string $singular, string $plural, string $symbol = '')
    {
        $this->singular = $singular !== '' ? $singular : ($plural !== '' ? $plural : 'XP');
        $this->plural = $plural !== '' ? $plural : $this->singular;
        $this->symbol = $symbol;
    }

    public static function fromSettings(SettingsService $settings): self
    {
        return new self((string)$settings->get('xp_singular'), (string)$settings->get('xp_plural'), (string)$settings->get('xp_symbol'));
    }

    /** Terminology of the current request's tenant (resolved once per request). */
    public static function current(): self
    {
        return self::$current ??= self::fromSettings(SettingsService::current());
    }

    /** Forget the request-level instance (after settings change, and in tests). */
    public static function reset(): void
    {
        self::$current = null;
    }

    public function xp(): string
    {
        return $this->singular;
    }

    public function xpPlural(): string
    {
        return $this->plural;
    }

    public function symbol(): string
    {
        return $this->symbol;
    }

    /** The unit for an amount: singular for exactly 1 (or -1), plural otherwise. */
    public function label(int $amount): string
    {
        return abs($amount) === 1 ? $this->singular : $this->plural;
    }

    /** "3,750 XP"; negative amounts keep their minus sign ("-250 XP"). */
    public function formatXp(int $amount): string
    {
        return number_format($amount) . ' ' . $this->label($amount);
    }

    /** Signed, for transaction history: "+500 XP", "−250 XP" (true minus sign), "0 XP". */
    public function formatSigned(int $amount): string
    {
        $sign = $amount > 0 ? '+' : ($amount < 0 ? "\u{2212}" : '');
        return $sign . number_format(abs($amount)) . ' ' . $this->label($amount);
    }

    /** With the optional symbol: a punctuation symbol is a prefix ("$3,750"), a word a suffix ("3,750 pt"). */
    public function formatWithSymbol(int $amount): string
    {
        if ($this->symbol === '') {
            return $this->formatXp($amount);
        }
        $number = number_format($amount);
        return preg_match('/^[^\p{L}\p{N}]+$/u', $this->symbol) ? $this->symbol . $number : $number . ' ' . $this->symbol;
    }

    /** For the client-side formatter (Gamification.formatPoints). */
    public function toArray(): array
    {
        return ['singular' => $this->singular, 'plural' => $this->plural, 'symbol' => $this->symbol];
    }
}
