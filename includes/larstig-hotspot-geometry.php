<?php

function trailHotspotEdges(array $points): array {
    return array_map(null,$points,[...array_slice($points,1),$points[0]]);
}

function trailHotspotSide(array $a, array $b, array $point): int {
    return ($b[0]-$a[0])*($point[1]-$a[1])-($b[1]-$a[1])*($point[0]-$a[0]);
}

function trailHotspotOnEdge(array $a, array $b, array $point): bool {
    return $point[0] >= min($a[0],$b[0]) && $point[0] <= max($a[0],$b[0]) &&
        $point[1] >= min($a[1],$b[1]) && $point[1] <= max($a[1],$b[1]);
}

function trailHotspotCrosses(array $a, array $b, array $c, array $d, bool $includingBoundary = false): bool {
    $abc = trailHotspotSide($a,$b,$c);
    $abd = trailHotspotSide($a,$b,$d);
    $cda = trailHotspotSide($c,$d,$a);
    $cdb = trailHotspotSide($c,$d,$b);
    if ($abc && $abd && $cda && $cdb && ($abc < 0) !== ($abd < 0) && ($cda < 0) !== ($cdb < 0)) return true;
    return $includingBoundary && ((!$abc && trailHotspotOnEdge($a,$b,$c)) ||
        (!$abd && trailHotspotOnEdge($a,$b,$d)) || (!$cda && trailHotspotOnEdge($c,$d,$a)) ||
        (!$cdb && trailHotspotOnEdge($c,$d,$b)));
}

function trailHotspotValidatePoints($value): array {
    $points = trailList($value,3,64,'Konturen');
    $seen = [];
    foreach ($points as $point) {
        trailList($point,2,2,'Konturpunkten');
        foreach ($point as $coordinate) {
            if (!is_int($coordinate) || $coordinate < 0 || $coordinate > 1000) {
                throw new QuizAiError('Konturpunkten måste ligga inom området.');
            }
        }
        $key = implode(',',$point);
        if (isset($seen[$key])) throw new QuizAiError('Rita om området så att konturen inte korsar sig själv.');
        $seen[$key] = true;
    }
    $edges = trailHotspotEdges($points);
    $area = 0;
    foreach ($edges as $index=>[$a,$b]) {
        $area += trailHotspotSide([0,0],$a,$b);
        for ($other = $index+2; $other < count($edges); $other++) {
            if ($index === 0 && $other === count($edges)-1) continue;
            [$c,$d] = $edges[$other];
            if (trailHotspotCrosses($a,$b,$c,$d,true)) {
                throw new QuizAiError('Rita om området så att konturen inte korsar sig själv.');
            }
        }
    }
    if (!$area) throw new QuizAiError('Rita en kontur som omsluter en yta.');
    return $points;
}

function trailHotspotOutline(array $area): array {
    $points = $area['points'] ?? [[0,0],[1000,0],[1000,1000],[0,1000]];
    return array_map(static fn($point)=>[
        1000*$area['x'] + $area['width']*$point[0],
        1000*$area['y'] + $area['height']*$point[1]
    ],$points);
}

function trailHotspotScanline(array $edges, float $y): array {
    $crossings = [];
    foreach ($edges as [$a,$b]) {
        if (($a[1] > $y) !== ($b[1] > $y)) {
            $crossings[] = $a[0]+($y-$a[1])*($b[0]-$a[0])/($b[1]-$a[1]);
        }
    }
    sort($crossings,SORT_NUMERIC);
    return array_chunk($crossings,2);
}

function trailHotspotOverlap(array $area, array $other): bool {
    if ($area['x'] >= $other['x']+$other['width'] || $other['x'] >= $area['x']+$area['width'] ||
        $area['y'] >= $other['y']+$other['height'] || $other['y'] >= $area['y']+$area['height']) return false;
    if ($area['shape'] !== 'polygon' && $other['shape'] !== 'polygon') return true;

    $first = trailHotspotOutline($area);
    $second = trailHotspotOutline($other);
    $edges = trailHotspotEdges($first);
    $otherEdges = trailHotspotEdges($second);
    foreach ($edges as [$a,$b]) {
        foreach ($otherEdges as [$c,$d]) {
            if (trailHotspotCrosses($a,$b,$c,$d)) return true;
        }
    }
    // Between vertex heights, the ordering of non-crossing edges stays fixed.
    // Scan the open intervals so neighboring areas can share a boundary.
    $heights = array_values(array_unique(array_column([...$first,...$second],1)));
    sort($heights,SORT_NUMERIC);
    for ($i = 1; $i < count($heights); $i++) {
        $y = ($heights[$i-1]+$heights[$i])/2;
        $a = trailHotspotScanline($edges,$y);
        $b = trailHotspotScanline($otherEdges,$y);
        foreach ($a as [$left,$right]) {
            foreach ($b as [$otherLeft,$otherRight]) {
                if (min($right,$otherRight)-max($left,$otherLeft) > 0.000001) return true;
            }
        }
    }
    return false;
}
