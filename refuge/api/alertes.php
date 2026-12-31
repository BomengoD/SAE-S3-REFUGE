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

try {
    $stmtAlertes = $pdo->query(
        'SELECT a.alert_id, at.at_name, a.alert_level, a.alert_provenance,
                a.alert_text, a.alert_publication_date, a.alert_expiration_date,
                COALESCE(t.town_name, it.town_name) AS town_name,
                COALESCE(a.town_insee_code, i.town_insee_code) AS town_insee_code,
                i.idt_reference,
                gz.zone_latitude, gz.zone_longitude, gz.zone_radius
         FROM alerts a
         JOIN alert_types at ON at.at_id = a.at_id
         LEFT JOIN towns t ON t.town_insee_code = a.town_insee_code
         LEFT JOIN incidents i ON i.idt_id = a.idt_id
         LEFT JOIN towns it ON it.town_insee_code = i.town_insee_code
         LEFT JOIN geographic_zones gz ON gz.zone_id = a.zone_id
         WHERE a.alert_publication_date <= CURRENT_TIMESTAMP
           AND a.alert_expiration_date > CURRENT_TIMESTAMP
         ORDER BY a.alert_publication_date DESC, a.alert_id DESC'
    );

    $alertes = [];
    foreach ($stmtAlertes->fetchAll() as $row) {
        $zone = null;
        if ($row['zone_latitude'] !== null && $row['zone_longitude'] !== null) {
            $zone = [
                'lat' => (float)$row['zone_latitude'],
                'lng' => (float)$row['zone_longitude'],
                'rayon_m' => (int)$row['zone_radius'],
            ];
        }
        $alertes[] = [
            'id' => (int)$row['alert_id'],
            'type' => $row['at_name'],
            'niveau' => $row['alert_level'],
            'provenance' => $row['alert_provenance'],
            'texte' => $row['alert_text'],
            'date_publication' => $row['alert_publication_date'],
            'date_expiration' => $row['alert_expiration_date'],
            'commune' => $row['town_name'],
            'code_insee' => $row['town_insee_code'],
            'incident_ref' => $row['idt_reference'],
            'zone' => $zone,
        ];
    }

    $stmtZones = $pdo->query(
        "SELECT i.idt_id, i.idt_reference, itype.idt_type_name, i.idt_description,
                i.idt_danger_level, i.idt_state, t.town_name,
                iz.zone_id, iz.zone_level,
                gz.zone_latitude, gz.zone_longitude, gz.zone_radius
         FROM incidents i
         JOIN incident_types itype ON itype.idt_type_id = i.idt_type_id
         JOIN towns t ON t.town_insee_code = i.town_insee_code
         JOIN incident_zones iz ON iz.idt_id = i.idt_id
         JOIN geographic_zones gz ON gz.zone_id = iz.zone_id
         WHERE i.idt_state IN ('En cours', 'Maîtrisé')
         ORDER BY i.idt_id DESC, iz.zone_level ASC"
    );

    $zonesIncidents = [];
    foreach ($stmtZones->fetchAll() as $row) {
        $zonesIncidents[] = [
            'idt_id' => (int)$row['idt_id'],
            'reference' => $row['idt_reference'],
            'type' => $row['idt_type_name'],
            'description' => $row['idt_description'],
            'niveau' => $row['idt_danger_level'],
            'etat' => $row['idt_state'],
            'commune' => $row['town_name'],
            'zone_id' => (int)$row['zone_id'],
            'zone_level' => (int)$row['zone_level'],
            'lat' => (float)$row['zone_latitude'],
            'lng' => (float)$row['zone_longitude'],
            'rayon_m' => (int)$row['zone_radius'],
        ];
    }

    echo json_encode([
        'alertes' => $alertes,
        'zones_incidents' => $zonesIncidents,
    ]);
} catch (Throwable $e) {
    error_log('api/alertes.php : ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['erreur' => 'Impossible de charger les alertes.']);
}
