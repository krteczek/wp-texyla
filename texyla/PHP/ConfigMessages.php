<?php

declare(strict_types=1);

namespace Texyla;

/**
 * Sestavování chyb a varování pro odpověď endpointu.
 *
 * Interní třída.
 *
 * @internal
 */
final class ConfigMessages
{
    /**
     * Přidá chybu. Anglický text `$message` je záložní; klient zprávu
     * překládá podle `$code` a doplňuje do ní `$params` (např. název syntaxe).
     *
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     * @param array<string, int|string> $params Proměnné části zprávy; položka `reason`
     *     rozlišuje varianty téhož kódu
     */
    public static function addError(
        array &$messages,
        string $code,
        string $message,
        array $params = [],
    ): void {
        $entry = [
            'code' => $code,
            'message' => $message,
        ];

        if ($params !== []) {
            $entry['params'] = $params;
        }

        $messages['error'][] = $entry;
    }

    /**
     * Přidá varování. Anglický text `$message` je záložní; klient zprávu
     * překládá podle `$code` a doplňuje do ní `$params` (např. název syntaxe).
     *
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     * @param array<string, int|string> $params Proměnné části zprávy; položka `reason`
     *     rozlišuje varianty téhož kódu
     */
    public static function addWarning(
        array &$messages,
        string $code,
        string $message,
        array $params = [],
    ): void {
        $entry = [
            'code' => $code,
            'message' => $message,
        ];

        if ($params !== []) {
            $entry['params'] = $params;
        }

        $messages['warning'][] = $entry;
    }
}
