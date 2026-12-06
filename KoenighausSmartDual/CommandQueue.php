<?php

/** Bounded, volatile latest-wins mailbox. No hardware I/O in this class. */
final class KSD_CommandQueue
{
    public const TTL = 15.0;
    public const QUIET = 0.25;
    public const MAX_QUIET = 1.0;
    public const POWER_GAP = 2.0;

    public static function EmptyState(): array
    {
        return ['pending'=>[], 'active'=>null, 'results'=>[], 'last'=>null, 'seq'=>0];
    }

    public static function Put(array $q, string $ident, mixed $value, string $token, float $now): array
    {
        if (!in_array($ident, ['Power','Setpoint','FrostMode'], true)) throw new InvalidArgumentException('Unbekannte Aktion.');
        if (($ident === 'Setpoint' && (!is_int($value) || $value < 5 || $value > 30)) ||
            ($ident !== 'Setpoint' && !is_bool($value))) throw new InvalidArgumentException('Ungueltiger Wert.');
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $token)) throw new InvalidArgumentException('Ungueltiges Token.');
        $old = $q['pending'][$ident] ?? null;
        $first = $old['first'] ?? $now;
        $q['seq']++;
        $q['pending'][$ident] = ['ident'=>$ident,'value'=>$value,'token'=>$token,
            'at'=>$now,'first'=>$first,'seq'=>$q['seq']];
        return $q;
    }

    public static function Result(array $q, array $entry, string $status, string $message = ''): array
    {
        $r = ['token'=>$entry['token'],'status'=>$status,'message'=>$message,'seq'=>$entry['seq']];
        $q['results'][$entry['ident']] = $r;
        $q['last'] = $r;
        return $q;
    }

    public static function Expire(array $q, float $now): array
    {
        foreach ($q['pending'] as $ident=>$entry) {
            // A local explicit disable must not be discarded while I/O is busy.
            if ($ident==='FrostMode' && $entry['value']===false) continue;
            if ($now - $entry['at'] > self::TTL) {
                unset($q['pending'][$ident]);
                $q = self::Result($q,$entry,'expired','Befehl abgelaufen; bitte erneut bedienen.');
            }
        }
        return $q;
    }

    public static function Take(array $q, float $now, float $lastPower): array
    {
        // The worker has the device lock. Any active entry here was interrupted.
        if ($q['active'] !== null) {
            $q = self::Result($q,$q['active'],'error','Unterbrochener Befehl; nicht wiederholt.');
            $q['active'] = null;
        }
        $q = self::Expire($q,$now);
        $entries = array_values($q['pending']);
        usort($entries, static function($a,$b) {
            // Local frost-mode changes first; otherwise FIFO among latest intents.
            $priority = (int)($b['ident']==='FrostMode') <=> (int)($a['ident']==='FrostMode');
            return $priority ?: ($a['seq'] <=> $b['seq']);
        });
        foreach ($entries as $entry) {
            if ($entry['ident'] !== 'FrostMode' &&
                $now-$entry['at'] < self::QUIET && $now-$entry['first'] < self::MAX_QUIET) continue;
            if ($entry['ident']==='Power' && $now-$lastPower < self::POWER_GAP) continue;
            unset($q['pending'][$entry['ident']]);
            $q['active']=$entry;
            break;
        }
        return $q;
    }

    public static function Finish(array $q, array $entry, string $status, string $message = ''): array
    {
        if (($q['active']['token'] ?? '') !== $entry['token']) return $q;
        $q['active']=null;
        return self::Result($q,$entry,$status,$message);
    }

    public static function Superseded(array $q, array $entry): bool
    {
        return isset($q['pending'][$entry['ident']]) &&
            $q['pending'][$entry['ident']]['seq'] > $entry['seq'];
    }
}
