<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit(json_encode(['erreur' => 'Méthode non autorisée.']));
}

function distance_km(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    $a = min(1.0, max(0.0, $a));
    return round(2 * $r * asin(sqrt($a)), 2);
}

function formater_centre(array $row, ?float $userLat = null, ?float $userLon = null): array
{
    $lat = (float)$row['center_latitude'];
    $lon = (float)$row['center_longitude'];

    return [
        'id' => (int)$row['center_id'],
        'nom' => $row['center_name'],
        'adresse' => $row['center_address'],
        'commune' => $row['town_name'],
        'code_insee' => $row['town_insee_code'],
        'lat' => $lat,
        'lng' => $lon,
        'capacite' => (int)$row['center_capacity'],
        'dispo' => (int)$row['center_available_place'],
        'etat' => $row['center_display_state'],
        'etat_brut' => $row['center_state'],
        'restauration' => ((int)$row['center_iscatering'] === 1),
        'pmr' => ((int)$row['center_isprm'] === 1),
        'animaux' => ((int)$row['center_isanimal'] === 1),
        'sanitaires' => ((int)$row['center_isplumbing'] === 1),
        'maj' => $row['center_upd_date'],
        'distance_km' => ($userLat !== null && $userLon !== null)
            ? distance_km($userLat, $userLon, $lat, $lon)
            : null,
    ];
}

$sqlBase = 'SELECT c.center_id, c.town_insee_code, t.town_name,
                   c.center_name, c.center_address,
                   c.center_latitude, c.center_longitude,
                   c.center_capacity, c.center_available_place,
                   c.center_state, c.center_display_state,
                   c.center_iscatering, c.center_isprm,
                   c.center_isanimal, c.center_isplumbing,
                   c.center_upd_date
            FROM v_centers c
            JOIN towns t ON t.town_insee_code = c.town_insee_code';

try {
    // Cas fiche individuelle : GET api/centres.php?id=1
    if (isset($_GET['id']) && $_GET['id'] !== '') {
        $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            http_response_code(400);
            exit(json_encode(['erreur' => 'Identifiant de centre invalide.']));
        }
        $stmt = $pdo->prepare($sqlBase . ' WHERE c.center_id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            http_response_code(404);
            exit(json_encode(['erreur' => 'Centre introuvable.']));
        }
        echo json_encode(['centre' => formater_centre($row)]);
        exit;
    }

    $where = [];
    $params = [];

    $commune = trim((string)($_GET['commune'] ?? ''));
    if ($commune !== '') {
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $commune) . '%';
        $where[] = "(LOWER(t.town_name) LIKE LOWER(:q1) ESCAPE '!'
                     OR LOWER(c.center_address) LIKE LOWER(:q2) ESCAPE '!'
                     OR LOWER(c.center_name) LIKE LOWER(:q3) ESCAPE '!'
                     OR LOWER(c.town_insee_code) LIKE LOWER(:q4) ESCAPE '!')";
        $params['q1'] = $pattern;
        $params['q2'] = $pattern;
        $params['q3'] = $pattern;
        $params['q4'] = $pattern;
    }

    $etat = (string)($_GET['etat'] ?? '');
    if (in_array($etat, ['Ouvert', 'Complet', 'Fermé'], true)) {
        $where[] = 'c.center_display_state = :etat';
        $params['etat'] = $etat;
    }
    if (($_GET['ouvert_uniquement'] ?? '') === '1') {
        $where[] = "c.center_state = 'Ouvert'";
    }
    if (($_GET['pmr'] ?? '') === '1') {
        $where[] = 'c.center_isprm = 1';
    }
    if (($_GET['animaux'] ?? '') === '1') {
        $where[] = 'c.center_isanimal = 1';
    }
    if (($_GET['restauration'] ?? '') === '1') {
        $where[] = 'c.center_iscatering = 1';
    }
    if (($_GET['sanitaires'] ?? '') === '1') {
        $where[] = 'c.center_isplumbing = 1';
    }

    $userLat = null;
    $userLon = null;
    if (isset($_GET['lat'], $_GET['lon']) && is_numeric($_GET['lat']) && is_numeric($_GET['lon'])) {
        $latCandidate = (float)$_GET['lat'];
        $lonCandidate = (float)$_GET['lon'];
        if (is_finite($latCandidate) && is_finite($lonCandidate)
            && $latCandidate >= -90 && $latCandidate <= 90
            && $lonCandidate >= -180 && $lonCandidate <= 180) {
            $userLat = $latCandidate;
            $userLon = $lonCandidate;
        }
    }

    $sql = $sqlBase;
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $centres = [];
    foreach ($stmt->fetchAll() as $row) {
        $centres[] = formater_centre($row, $userLat, $userLon);
    }

    $ordreEtat = ['Ouvert' => 0, 'Complet' => 1, 'Fermé' => 2];
    usort($centres, static function (array $a, array $b) use ($ordreEtat): int {
        $cmpEtat = ($ordreEtat[$a['etat']] ?? 9) <=> ($ordreEtat[$b['etat']] ?? 9);
        if ($cmpEtat !== 0) {
            return $cmpEtat;
        }
        if ($a['distance_km'] !== null && $b['distance_km'] !== null) {
            return $a['distance_km'] <=> $b['distance_km'];
        }
        return strcmp($a['nom'], $b['nom']);
    });

    echo json_encode(['centres' => $centres, 'total' => count($centres)]);
} catch (Throwable $e) {
    error_log('api/centres.php : ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['erreur' => 'Impossible de charger les centres.']);
}
