<?php

namespace App\Services;

/**
 * Codice di invito per registrarsi. Vuoto = registrazione aperta a chiunque abbia il link.
 */
class RegistrationGate
{
    public const SETTING_KEY = 'registration_code';

    public static function code(): ?string
    {
        $code = trim((string) SettingManager::get(self::SETTING_KEY));

        return $code === '' ? null : $code;
    }

    public static function requiresCode(): bool
    {
        return self::code() !== null;
    }

    public static function setCode(?string $code): void
    {
        SettingManager::set(self::SETTING_KEY, trim((string) $code));
    }

    /** Confronto senza differenze di maiuscole e spazi esterni */
    public static function accepts(?string $given): bool
    {
        $code = self::code();

        return $code === null
            || hash_equals(mb_strtolower($code), mb_strtolower(trim((string) $given)));
    }
}
