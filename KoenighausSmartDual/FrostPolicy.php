<?php

final class KSD_FrostPolicy
{
    public const ON_AT = 1;
    public const OFF_AT = 3;
    public const FALLBACK_SETPOINT = 5;

    public static function Demand(int $temperature, bool $previous): bool
    {
        if ($temperature < -30 || $temperature > 80) {
            throw new RuntimeException('Frostschutz: Temperatur ausserhalb Plausibilitaetsbereich.');
        }
        if ($temperature <= self::ON_AT) return true;
        if ($temperature >= self::OFF_AT) return false;
        return $previous;
    }
}
