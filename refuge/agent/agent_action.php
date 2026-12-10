<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_post();

if (!isset($_SESSION['user_id'])) {
    auth_page('Connexion requise', 'Connectez-vous avant de réaliser cette action.', 'connexion.html', 'Se connecter', 401);
}
// auth_core.php ne définit pas de système de rôles. Si un rôle est injecté par le futur mécanisme
// d'authentification, appliquer la restriction agent; les comptes actuels n'ont pas de colonne rôle.
if (isset($_SESSION['user_role']) && !in_array($_SESSION['user_role'], ['agent', 'admin'], true)) {
    auth_page('Accès refusé', 'Cette action est réservée aux agents.', 'index(1).html', 'Retour', 403);
}
$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
    auth_page('Action refusée', 'Le formulaire a expiré. Rechargez la page puis réessayez.', 'index(1).html', 'Retour', 403);
}

$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
if ($driver === 'mysql') {
    $pdo->exec("CREATE TABLE IF NOT EXISTS agent_centres (id VARCHAR(64) PRIMARY KEY, nom VARCHAR(100) NOT NULL, adr VARCHAR(255) NOT NULL, com VARCHAR(120) NOT NULL, cp VARCHAR(5) NOT NULL, lat DECIMAL(10,7) NOT NULL, lng DECIMAL(10,7) NOT NULL, cap INT NOT NULL, etat VARCHAR(16) NOT NULL, dispo INT NULL, pmr TINYINT NOT NULL DEFAULT 0, ani TINYINT NOT NULL DEFAULT 0, san TINYINT NOT NULL DEFAULT 0, res TINYINT NOT NULL DEFAULT 0, rem VARCHAR(300) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS agent_alertes (id VARCHAR(64) PRIMARY KEY, type VARCHAR(32) NOT NULL, titre VARCHAR(100) NOT NULL, msg VARCHAR(500) NOT NULL, cible VARCHAR(24) NOT NULL, ref VARCHAR(255) NOT NULL, exo TINYINT NOT NULL, agent_id BIGINT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS agent_incendies (id VARCHAR(64) PRIMARY KEY, ref VARCHAR(64) NOT NULL, type VARCHAR(100) NOT NULL, description VARCHAR(500) NOT NULL, date_debut DATE NOT NULL, niveau VARCHAR(24) NOT NULL, commune VARCHAR(120) NOT NULL, zone VARCHAR(80) NOT NULL, rayon DECIMAL(8,2) NOT NULL, etat VARCHAR(24) NOT NULL, created_by BIGINT NOT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} else {
    $pdo->exec("CREATE TABLE IF NOT EXISTS agent_centres (id TEXT PRIMARY KEY, nom TEXT NOT NULL, adr TEXT NOT NULL, com TEXT NOT NULL, cp TEXT NOT NULL, lat REAL NOT NULL, lng REAL NOT NULL, cap INTEGER NOT NULL, etat TEXT NOT NULL, dispo INTEGER, pmr INTEGER NOT NULL DEFAULT 0, ani INTEGER NOT NULL DEFAULT 0, san INTEGER NOT NULL DEFAULT 0, res INTEGER NOT NULL DEFAULT 0, rem TEXT NOT NULL DEFAULT '')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS agent_alertes (id TEXT PRIMARY KEY, type TEXT NOT NULL, titre TEXT NOT NULL, msg TEXT NOT NULL, cible TEXT NOT NULL, ref TEXT NOT NULL, exo INTEGER NOT NULL, agent_id INTEGER NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS agent_incendies (id TEXT PRIMARY KEY, ref TEXT NOT NULL, type TEXT NOT NULL, description TEXT NOT NULL, date_debut TEXT NOT NULL, niveau TEXT NOT NULL, commune TEXT NOT NULL, zone TEXT NOT NULL, rayon REAL NOT NULL, etat TEXT NOT NULL, created_by INTEGER NOT NULL, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
}

function field(string $name, int $max = 255): string {
    $value = trim((string)($_POST[$name] ?? ''));
    if (preg_match_all('/./us', $value) > $max) {
        auth_page('Données invalides', 'Un champ dépasse la longueur autorisée.', 'index(1).html', 'Retour', 422);
    }
    return $value;
}
function number_field(string $name, float $min, float $max): float {
    $raw = (string)($_POST[$name] ?? '');
    if ($raw === '' || !is_numeric($raw)) auth_page('Données invalides', 'Une valeur numérique est invalide.', 'index(1).html', 'Retour', 422);
    $value = (float)$raw;
    if (!is_finite($value) || $value < $min || $value > $max) auth_page('Données invalides', 'Une valeur numérique est hors limites.', 'index(1).html', 'Retour', 422);
    return $value;
}
function valid_choice(string $value, array $allowed, string $label): string {
    if (!in_array($value, $allowed, true)) auth_page('Données invalides', 'Valeur invalide pour : ' . $label . '.', 'index(1).html', 'Retour', 422);
    return $value;
}
function record_id(string $prefix): string {
    $id = trim((string)($_POST['id'] ?? ''));
    if ($id === '') return $prefix . '-' . strtoupper(bin2hex(random_bytes(5)));
    if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) auth_page('Données invalides', 'Identifiant invalide.', 'index(1).html', 'Retour', 422);
    return $id;
}

$action = (string)($_POST['action'] ?? '');
try {
    switch ($action) {
        case 'centre_save':
            $nom=field('nom',100); $adr=field('adr'); $com=field('com',120); $cp=field('cp',5);
            if ($nom==='' || $adr==='' || $com==='' || !preg_match('/^[0-9]{5}$/',$cp)) auth_page('Données invalides','Vérifiez le nom, l’adresse, la commune et le code postal.','centre-form.html','Recommencer',422);
            $lat=number_field('lat',-90,90); $lng=number_field('lng',-180,180); $cap=(int)number_field('cap',1,1000000);
            $etat=valid_choice(field('etat',16),['FERMÉ','OUVERT','COMPLET'],'état'); $id=record_id('CA');
            if ($driver==='mysql') {
                $stmt=$pdo->prepare('INSERT INTO agent_centres (id,nom,adr,com,cp,lat,lng,cap,etat,dispo) VALUES (:id,:nom,:adr,:com,:cp,:lat,:lng,:cap,:etat,:dispo) ON DUPLICATE KEY UPDATE nom=VALUES(nom),adr=VALUES(adr),com=VALUES(com),cp=VALUES(cp),lat=VALUES(lat),lng=VALUES(lng),cap=VALUES(cap),etat=VALUES(etat)');
            } else {
                $stmt=$pdo->prepare('INSERT INTO agent_centres (id,nom,adr,com,cp,lat,lng,cap,etat,dispo) VALUES (:id,:nom,:adr,:com,:cp,:lat,:lng,:cap,:etat,:dispo) ON CONFLICT(id) DO UPDATE SET nom=excluded.nom,adr=excluded.adr,com=excluded.com,cp=excluded.cp,lat=excluded.lat,lng=excluded.lng,cap=excluded.cap,etat=excluded.etat');
            }
            $stmt->execute(compact('id','nom','adr','com','cp','lat','lng','cap','etat')+['dispo'=>0]);
            break;
        case 'centre_status':
            $id=record_id('CA'); $etat=valid_choice(field('etat',16),['FERMÉ','OUVERT','COMPLET'],'état'); $dispo=(int)number_field('dispo',0,1000000);
            $q=$pdo->prepare('UPDATE agent_centres SET etat=:etat,dispo=:dispo WHERE id=:id'); $q->execute(compact('etat','dispo','id'));
            if ($q->rowCount()===0) auth_page('Centre introuvable','Le centre doit d’abord être créé dans la base de données.','centres(1).html','Retour',404);
            break;
        case 'centre_features':
            $id=record_id('CA'); $features=[]; foreach(['pmr','ani','san','res'] as $k) $features[$k]=isset($_POST[$k])?1:0;
            $rem=field('rem',300); $q=$pdo->prepare('UPDATE agent_centres SET pmr=:pmr,ani=:ani,san=:san,res=:res,rem=:rem WHERE id=:id');
            $q->execute($features+compact('rem','id'));
            if ($q->rowCount()===0) auth_page('Centre introuvable','Le centre doit d’abord être créé dans la base de données.','centres(1).html','Retour',404);
            break;
        case 'alert_save':
            $type=valid_choice(field('type',32),['information','recommandation','alerte','consigne'],'type'); $titre=field('titre',100); $msg=field('msg',500);
            $cible=valid_choice(field('cible',24),['commune','zone','incendie'],'cible'); $ref=field('ref',255);
            if ($titre==='' || $msg==='' || $ref==='') auth_page('Données invalides','Le titre, le message et la référence sont obligatoires.','alerte-form.html','Recommencer',422);
            $id=record_id('AL'); $exo=isset($_POST['exo'])?1:0; $agent=(int)$_SESSION['user_id'];
            if ($driver==='mysql') {
                $q=$pdo->prepare('INSERT INTO agent_alertes (id,type,titre,msg,cible,ref,exo,agent_id) VALUES (:id,:type,:titre,:msg,:cible,:ref,:exo,:agent_id) ON DUPLICATE KEY UPDATE type=VALUES(type),titre=VALUES(titre),msg=VALUES(msg),cible=VALUES(cible),ref=VALUES(ref),exo=VALUES(exo),agent_id=VALUES(agent_id)');
            } else {
                $q=$pdo->prepare('INSERT INTO agent_alertes (id,type,titre,msg,cible,ref,exo,agent_id) VALUES (:id,:type,:titre,:msg,:cible,:ref,:exo,:agent_id) ON CONFLICT(id) DO UPDATE SET type=excluded.type,titre=excluded.titre,msg=excluded.msg,cible=excluded.cible,ref=excluded.ref,exo=excluded.exo,agent_id=excluded.agent_id');
            }
            $q->execute(compact('id','type','titre','msg','cible','ref','exo')+['agent_id'=>$agent]); break;
        case 'fire_save':
            $ref=field('ref',64); if ($ref==='' || !preg_match('/^INC-[A-Za-z0-9-]+$/',$ref)) auth_page('Données invalides','Référence d’incendie invalide.','incendie-form.html','Recommencer',422);
            $type=field('type',100); $description=field('desc',500); $date_debut=field('date',10); $niveau=valid_choice(field('niv',24),['Faible','Moyen','Élevé','Critique'],'niveau');
            $commune=field('com',120); $zone=field('zone',80); $rayon=number_field('rayon',0.1,10000); $etat=valid_choice(field('etat',24),['En cours','Maîtrisé','Clôturé'],'état');
            if ($type==='' || $description==='' || $commune==='' || !preg_match('/^-?\d{1,2}(?:\.\d+)?,\s*-?\d{1,3}(?:\.\d+)?$/',$zone) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$date_debut)) auth_page('Données invalides','Vérifiez les informations de l’incendie.','incendie-form.html','Recommencer',422);
            $id=record_id('F'); $created_by=(int)$_SESSION['user_id']; $q=$pdo->prepare('INSERT INTO agent_incendies (id,ref,type,description,date_debut,niveau,commune,zone,rayon,etat,created_by) VALUES (:id,:ref,:type,:description,:date_debut,:niveau,:commune,:zone,:rayon,:etat,:created_by)');
            $q->execute(compact('id','ref','type','description','date_debut','niveau','commune','zone','rayon','etat','created_by')); break;
        case 'fire_close':
            $id=record_id('INC'); $q=$pdo->prepare("UPDATE agent_incendies SET etat='Clôturé' WHERE id=:id OR ref=:ref"); $q->execute(['id'=>$id,'ref'=>$id]);
            if ($q->rowCount()===0) auth_page('Incendie introuvable','Aucun enregistrement correspondant n’a été trouvé.','incendies.html','Retour',404);
            break;
        default: auth_page('Action inconnue','Cette action n’est pas reconnue.','index(1).html','Retour',400);
    }
} catch (PDOException $e) {
    auth_page('Enregistrement impossible','La base de données a refusé l’opération. Vérifiez l’identifiant et réessayez.','index(1).html','Retour',500);
}
$dest = str_starts_with($action,'centre_') ? 'centres(1).html' : (str_starts_with($action,'fire_') ? 'incendies.html' : 'alertes(1).html');
header('Location: ' . $dest, true, 303);
exit;
