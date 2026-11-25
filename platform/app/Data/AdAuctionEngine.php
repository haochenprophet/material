<?php
declare(strict_types=1);

/** Ad auction: eCPM ranking, quality weighting, second-price clearing, budget guards. */
final class AdAuctionEngine
{
    /** @param array<int,array{id:string|int,bid:float,quality:float,budget?:float,blocked?:bool}> $bids */
    public function run(array $bids, int $slots = 1, float $reserve = 0.0): array
    {
        if ($slots < 1) { throw new InvalidArgumentException('广告位非法'); }
        $ranked = [];
        foreach ($bids as $b) {
            $id = (string) ($b['id'] ?? '');
            $bid = (float) ($b['bid'] ?? 0);
            $quality = (float) ($b['quality'] ?? 1);
            if ($id === '' || $bid < 0 || $quality < 0) { throw new InvalidArgumentException('出价非法'); }
            if (($b['blocked'] ?? false) === true) { continue; }
            if (isset($b['budget']) && (float) $b['budget'] <= 0) { continue; }
            $ecpm = $bid * $quality;
            if ($ecpm < $reserve) { continue; }
            $ranked[] = ['id' => $id, 'bid' => $bid, 'quality' => $quality, 'ecpm' => round($ecpm, 4), 'clearing' => 0.0];
        }
        usort($ranked, static fn(array $a, array $b): int => $b['ecpm'] <=> $a['ecpm']);
        $winners = array_slice($ranked, 0, $slots);
        foreach ($winners as $i => &$w) {
            $next = $ranked[$i + 1] ?? null;
            $w['clearing'] = $next === null ? round(max($reserve, 0.01) / max(0.0001, $w['quality']), 2) : round(($next['ecpm'] + 0.01) / max(0.0001, $w['quality']), 2);
            $w['clearing'] = max($w['clearing'], 0.01);
        }
        return ['winners' => $winners, 'ranked' => $ranked, 'clearing_price' => $winners[0]['clearing'] ?? 0.0];
    }
}
