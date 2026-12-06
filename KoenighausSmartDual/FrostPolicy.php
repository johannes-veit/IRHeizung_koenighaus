<?php

final class KSD_FrostPolicy
{
    public const ON_AT = 1;
    public const OFF_AT = 3;

    // 'owned' indicates a confirmed frost-started cycle, never manual ON.
    public static function Plan(int $temperature, bool $power, int $setpoint, bool $owned, int $ownedSetpoint): array
    {
        if ($temperature < -30 || $temperature > 80) {
            throw new RuntimeException('Frostschutz: Temperatur ausserhalb Plausibilitaetsbereich.');
        }
        if ($owned && (!$power || $setpoint !== $ownedSetpoint)) $owned = false;
        if (!$power && $temperature <= self::ON_AT) return ['owned' => false, 'command' => 'start'];
        if ($power && $owned && $temperature >= self::OFF_AT) return ['owned' => true, 'command' => 'stop'];
        return ['owned' => $owned, 'command' => 'none'];
    }
}
