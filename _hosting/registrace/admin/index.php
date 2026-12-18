<?php
/** MEZI SMĚRY — administrace registrací */
require __DIR__ . '/../inc/lib.php';
session_boot();
$pdo = db();

/** Minimalistické čárové SVG ikony (stroke = aktuální barva textu). */
function ikona(string $n, int $px = 15): string {
    $p = [
        'ucastnici' => '<circle cx="5.5" cy="5" r="2.5"/><path d="M1.5 13.5c0-2.8 1.8-4.5 4-4.5s4 1.7 4 4.5"/><circle cx="11.8" cy="5.5" r="1.9"/><path d="M12.5 9.3c1.5.5 2.3 1.9 2.3 4.2"/>',
        'opakovani' => '<path d="M13.8 8a5.8 5.8 0 1 1-1.7-4.1"/><path d="M12.6 1.3v2.9H9.7"/>',
        'pridat'    => '<path d="M8 3.2v9.6M3.2 8h9.6"/>',
        'import'    => '<path d="M9.5 1.5h-5a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1h7a1 1 0 0 0 1-1V4.5z"/><path d="M9.5 1.5v3h3"/>',
        'pristupy'  => '<circle cx="5" cy="11" r="3"/><path d="M7.1 8.9 14 2M11.3 4.7l2.1 2.1"/>',
        'system'    => '<path d="M2 4.3h5.9M11.5 4.3H14M2 11.7h2.5M8.1 11.7H14"/><circle cx="9.7" cy="4.3" r="1.7"/><circle cx="6.3" cy="11.7" r="1.7"/>',
        'faktura'   => '<path d="M3.5 1.5h9v13h-9z"/><path d="M5.5 4.5h5M5.5 7h5M5.5 9.5h3"/>',
        'postel'    => '<path d="M1.5 12.5v-7"/><circle cx="4.3" cy="7.8" r="1.3"/><path d="M7 9.3h5a2.5 2.5 0 0 1 2.5 2.5v.7"/><path d="M1.5 10.8h13v1.7"/>',
        'stazeni'   => '<path d="M8 2.5v8M4.8 7.3 8 10.5l3.2-3.2"/><path d="M2.5 13.5h11"/>',
    ];
    return '<svg class="ik" width="' . $px . '" height="' . $px . '" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
}

$a = $_GET['a'] ?? 'prehled';
$zprava = ''; $chyba = '';

// ---------- První spuštění: založení prvního správce ----------
$pocet_adminu = (int)$pdo->query('SELECT COUNT(*) FROM admini')->fetchColumn();
if ($pocet_adminu === 0) { $a = 'setup'; }

if ($a === 'setup' && $_SERVER['REQUEST_METHOD'] === 'POST' && $pocet_adminu === 0) {
    csrf_check();
    $em = clean($_POST['email'] ?? ''); $jm = clean($_POST['jmeno'] ?? '');
    $h1 = (string)($_POST['heslo'] ?? ''); $h2 = (string)($_POST['heslo2'] ?? '');
    if (!valid_email($em)) { $chyba = 'Zadejte platný e-mail.'; }
    elseif (strlen($h1) < 10) { $chyba = 'Heslo musí mít alespoň 10 znaků.'; }
    elseif ($h1 !== $h2) { $chyba = 'Hesla se neshodují.'; }
    else {
        $pdo->prepare('INSERT INTO admini (email, jmeno, heslo) VALUES (?,?,?)')
            ->execute([$em, $jm, password_hash($h1, PASSWORD_DEFAULT)]);
        $_SESSION['admin'] = ['id' => (int)$pdo->lastInsertId(), 'email' => $em, 'jmeno' => $jm];
        header('Location: ?a=prehled'); exit;
    }
}

// ---------- Přihlášení / odhlášení ----------
if ($a === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    usleep(400000); // zpomalení hádání hesel
    $st = $pdo->prepare('SELECT * FROM admini WHERE email = ?');
    $st->execute([clean($_POST['email'] ?? '')]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if ($u && password_verify((string)($_POST['heslo'] ?? ''), $u['heslo'])) {
        session_regenerate_id(true);
        $_SESSION['admin'] = ['id' => (int)$u['id'], 'email' => $u['email'], 'jmeno' => $u['jmeno']];
        header('Location: ?a=prehled'); exit;
    }
    $chyba = 'Nesprávný e-mail nebo heslo.';
}
if ($a === 'logout') { session_destroy(); header('Location: ?a=login'); exit; }

// ---------- Chráněné akce ----------
$admin = null;
if (!in_array($a, ['login', 'setup'], true)) { $admin = require_admin(); }

$rocniky = $pdo->query("SELECT DISTINCT rocnik FROM registrace ORDER BY rocnik DESC")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array(AKTUALNI_ROCNIK, $rocniky, true)) { array_unshift($rocniky, AKTUALNI_ROCNIK); }

/** Návrat na místo, odkud akce přišla (detail účastníka, nebo přehled s filtry). */
function zpet_url(): string {
    $uid = (int)($_POST['zpet_uid'] ?? 0);
    if ($uid) { return '?a=detail&uid=' . $uid; }
    $q = ['a' => 'prehled'];
    foreach (['rocnik' => 'zpet_rocnik', 'stav' => 'zpet_stav', 'q' => 'zpet_q'] as $k => $p) {
        $v = clean($_POST[$p] ?? '');
        if ($v !== '') { $q[$k] = $v; }
    }
    return '?' . http_build_query($q);
}

if ($admin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if ($a === 'pridat') {
        $em = clean($_POST['email'] ?? '');
        if (!valid_email($em)) { $chyba = 'Zadejte platný e-mail.'; }
        elseif (clean($_POST['jmeno'] ?? '') === '' || clean($_POST['prijmeni'] ?? '') === '') { $chyba = 'Vyplňte jméno a příjmení.'; }
        else {
            $v = zaregistruj(
                ['email'=>$em, 'titul'=>clean($_POST['titul'] ?? ''), 'jmeno'=>clean($_POST['jmeno'] ?? ''),
                 'prijmeni'=>clean($_POST['prijmeni'] ?? ''), 'telefon'=>clean($_POST['telefon'] ?? ''),
                 'specializace'=>clean($_POST['specializace'] ?? '')],
                clean($_POST['rocnik'] ?? AKTUALNI_ROCNIK) ?: AKTUALNI_ROCNIK, 'manuálně', [],
                max(1, min(10, (int)($_POST['pocet_osob'] ?? 1))));
            $zprava = $v['duplicitni'] ? 'Účastník už byl na tento ročník registrovaný — údaje byly doplněny.' : 'Účastník byl zaregistrován.';
            header('Location: ?a=detail&uid=' . (int)$v['ucastnik_id'] . '&m=' . urlencode($zprava)); exit;
        }
    }

    if ($a === 'import') {
        $rocnik = clean($_POST['rocnik'] ?? '') ?: AKTUALNI_ROCNIK;
        $data = '';
        if (!empty($_FILES['soubor']['tmp_name'])) { $data = (string)file_get_contents($_FILES['soubor']['tmp_name']); }
        if ($data === '') { $data = (string)($_POST['data'] ?? ''); }
        $data = preg_replace('/^\xEF\xBB\xBF/', '', $data); // BOM
        $novych = 0; $duplicit = 0; $spatnych = 0;
        foreach (preg_split('/\r\n|\r|\n/', $data) as $radek) {
            $radek = trim($radek);
            if ($radek === '') continue;
            $odd = (substr_count($radek, ';') >= substr_count($radek, ',')) ? ';' : ',';
            $c = array_map('trim', str_getcsv($radek, $odd, '"', '\\'));
            // formát: email;titul;jmeno;prijmeni;telefon  (hlavičku přeskočit)
            if (!isset($c[0]) || !valid_email($c[0])) { if (stripos($radek, 'mail') === false) $spatnych++; continue; }
            $v = zaregistruj(
                ['email'=>$c[0], 'titul'=>clean($c[1] ?? ''), 'jmeno'=>clean($c[2] ?? ''),
                 'prijmeni'=>clean($c[3] ?? ($c[2] ?? '')), 'telefon'=>clean($c[4] ?? ''), 'specializace'=>clean($c[5] ?? '')],
                $rocnik, 'import');
            $v['duplicitni'] ? $duplicit++ : $novych++;
        }
        $zprava = "Import ročníku $rocnik: $novych nových, $duplicit už existovalo" . ($spatnych ? ", $spatnych řádků přeskočeno (neplatný e-mail)" : '') . '.';
        $a = 'prehled';
    }

    if ($a === 'stav') {
        $povolene = ['nová','potvrzená','zaplacená','zrušená'];
        $novy = $_POST['stav'] ?? '';
        if (in_array($novy, $povolene, true)) {
            $pdo->prepare('UPDATE registrace SET stav = ? WHERE id = ?')->execute([$novy, (int)($_POST['id'] ?? 0)]);
        }
        header('Location: ' . zpet_url()); exit;
    }

    if ($a === 'smazat') {
        $pdo->prepare('DELETE FROM registrace WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
        // účastníky bez registrací nechávám v databázi kontaktů záměrně
        header('Location: ' . zpet_url()); exit;
    }

    if ($a === 'ucastnik-uloz') {
        $uid = (int)($_POST['uid'] ?? 0);
        $em = clean($_POST['email'] ?? '');
        if (!valid_email($em)) { $chyba = 'Zadejte platný e-mail.'; $a = 'detail'; $_GET['uid'] = $uid; }
        elseif (clean($_POST['jmeno'] ?? '') === '' || clean($_POST['prijmeni'] ?? '') === '') { $chyba = 'Vyplňte jméno a příjmení.'; $a = 'detail'; $_GET['uid'] = $uid; }
        else {
            try {
                $pdo->prepare('UPDATE ucastnici SET email=?, titul=?, jmeno=?, prijmeni=?, telefon=?, specializace=?, clk=?, poznamka=? WHERE id=?')
                    ->execute([$em, clean($_POST['titul'] ?? ''), clean($_POST['jmeno'] ?? ''), clean($_POST['prijmeni'] ?? ''),
                               clean($_POST['telefon'] ?? ''), clean($_POST['specializace'] ?? ''), clean($_POST['clk'] ?? ''),
                               clean($_POST['poznamka'] ?? '', 1000), $uid]);
                header('Location: ?a=detail&uid=' . $uid . '&m=' . urlencode('Údaje účastníka uloženy.')); exit;
            } catch (PDOException $ex) {
                $chyba = 'Tento e-mail už má jiný účastník.'; $a = 'detail'; $_GET['uid'] = $uid;
            }
        }
    }

    if ($a === 'registrace-uloz') {
        $rid = (int)($_POST['id'] ?? 0);
        $uid = (int)($_POST['uid'] ?? 0);
        $pop = in_array($_POST['poplatek'] ?? '', ['časná','pozdní',''], true) ? (string)$_POST['poplatek'] : '';
        $pdo->prepare('UPDATE registrace SET pocet_osob=?, poplatek=?, ubytovani=?, fakt_nazev=?, fakt_ico=?, fakt_dic=?, fakt_adresa=?, poznamka=? WHERE id=?')
            ->execute([max(1, min(10, (int)($_POST['pocet_osob'] ?? 1))),
                       $pop, empty($_POST['ubytovani']) ? 0 : 1,
                       clean($_POST['fakt_nazev'] ?? ''), clean($_POST['fakt_ico'] ?? ''), clean($_POST['fakt_dic'] ?? ''),
                       clean($_POST['fakt_adresa'] ?? ''), clean($_POST['poznamka'] ?? '', 1000), $rid]);
        header('Location: ?a=detail&uid=' . $uid . '&m=' . urlencode('Registrace uložena.')); exit;
    }

    if ($a === 'spravci-pridat') {
        $em = clean($_POST['email'] ?? ''); $h = (string)($_POST['heslo'] ?? '');
        if (!valid_email($em)) { $chyba = 'Zadejte platný e-mail.'; }
        elseif (strlen($h) < 10) { $chyba = 'Heslo musí mít alespoň 10 znaků.'; }
        else {
            try {
                $pdo->prepare('INSERT INTO admini (email, jmeno, heslo) VALUES (?,?,?)')
                    ->execute([$em, clean($_POST['jmeno'] ?? ''), password_hash($h, PASSWORD_DEFAULT)]);
                $zprava = 'Přístup vytvořen. Předejte přihlašovací údaje bezpečnou cestou a požádejte o změnu hesla po prvním přihlášení.';
            } catch (PDOException $ex) { $chyba = 'Tento e-mail už přístup má.'; }
        }
        $a = 'spravci';
    }

    if ($a === 'spravci-smazat') {
        if ((int)($_POST['id'] ?? 0) === (int)$admin['id']) { $chyba = 'Nemůžete smazat sami sebe.'; }
        elseif ((int)$pdo->query('SELECT COUNT(*) FROM admini')->fetchColumn() <= 1) { $chyba = 'Poslední přístup nelze smazat.'; }
        else { $pdo->prepare('DELETE FROM admini WHERE id = ?')->execute([(int)$_POST['id']]); $zprava = 'Přístup smazán.'; }
        $a = 'spravci';
    }

    if ($a === 'aktualizovat') {
        $v = aktualizuj_z_githubu();
        if ($v['ok']) { $zprava = $v['zprava']; } else { $chyba = $v['zprava']; }
        $a = 'system';
    }

    if ($a === 'heslo') {
        $h1 = (string)($_POST['heslo'] ?? '');
        if (strlen($h1) < 10) { $chyba = 'Heslo musí mít alespoň 10 znaků.'; }
        elseif ($h1 !== (string)($_POST['heslo2'] ?? '')) { $chyba = 'Hesla se neshodují.'; }
        else {
            $pdo->prepare('UPDATE admini SET heslo = ? WHERE id = ?')
                ->execute([password_hash($h1, PASSWORD_DEFAULT), (int)$admin['id']]);
            $zprava = 'Heslo změněno.'; $a = 'prehled';
        }
    }
}

if ($admin && isset($_GET['m']) && $zprava === '') { $zprava = clean((string)$_GET['m']); }

// ---------- Export CSV ----------
if ($admin && $a === 'export') {
    $rocnik = clean($_GET['rocnik'] ?? '');
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="mezismery-ucastnici' . ($rocnik ? "-$rocnik" : '') . '.csv"');
    echo "\xEF\xBB\xBF"; // BOM pro Excel
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email','titul','jmeno','prijmeni','telefon','specializace','cislo_clk','pocet_osob','poplatek','cena_za_osobu_kc','cena_celkem_kc','zajem_o_ubytovani','rocnik','stav','zdroj','fakt_nazev','fakt_ico','fakt_dic','fakt_adresa','registrovano'], ';', '"', '\\');
    $sql = "SELECT u.email,u.titul,u.jmeno,u.prijmeni,u.telefon,u.specializace,u.clk,r.pocet_osob,r.poplatek,
                   r.cena_za_osobu,r.cena_celkem,
                   CASE WHEN r.ubytovani = 1 THEN 'ano' ELSE 'ne' END,
                   r.rocnik,r.stav,r.zdroj,r.fakt_nazev,r.fakt_ico,r.fakt_dic,r.fakt_adresa,r.vytvoreno
            FROM registrace r JOIN ucastnici u ON u.id = r.ucastnik_id";
    $par = [];
    if ($rocnik) { $sql .= ' WHERE r.rocnik = ?'; $par[] = $rocnik; }
    $sql .= ' ORDER BY r.vytvoreno DESC';
    $st = $pdo->prepare($sql); $st->execute($par);
    while ($row = $st->fetch(PDO::FETCH_NUM)) { fputcsv($out, $row, ';', '"', '\\'); }
    exit;
}

// ---------- Data pro zobrazení ----------
$vybrany_rocnik = clean($_GET['rocnik'] ?? '');
$vybrany_stav   = clean($_GET['stav'] ?? '');
$hledat         = clean($_GET['q'] ?? '');
$stavy          = ['nová','potvrzená','zaplacená','zrušená'];

function nacti_registrace(PDO $pdo, string $rocnik, string $stav, string $q): array {
    $sql = 'SELECT r.id, r.rocnik, r.stav, r.zdroj, r.vytvoreno, r.fakt_nazev, r.fakt_ico, r.pocet_osob, r.ubytovani,
                   u.id AS uid, u.email, u.titul, u.jmeno, u.prijmeni, u.telefon, u.specializace,
                   (SELECT COUNT(*) FROM registrace r2 WHERE r2.ucastnik_id = u.id) AS pocet_rocniku
            FROM registrace r JOIN ucastnici u ON u.id = r.ucastnik_id WHERE 1=1';
    $par = [];
    if ($rocnik) { $sql .= ' AND r.rocnik = ?'; $par[] = $rocnik; }
    if ($stav)   { $sql .= ' AND r.stav = ?'; $par[] = $stav; }
    if ($q) { $sql .= " AND (u.email LIKE ? OR u.jmeno LIKE ? OR u.prijmeni LIKE ? OR u.telefon LIKE ? OR (u.jmeno || ' ' || u.prijmeni) LIKE ?)";
              $w = "%$q%"; array_push($par, $w, $w, $w, $w, $w); }
    $sql .= ' ORDER BY r.vytvoreno DESC LIMIT 1000';
    $st = $pdo->prepare($sql); $st->execute($par);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

$detail_u = null; $detail_reg = [];
if ($admin && $a === 'detail') {
    $uid = (int)($_GET['uid'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM ucastnici WHERE id = ?'); $st->execute([$uid]);
    $detail_u = $st->fetch(PDO::FETCH_ASSOC);
    if (!$detail_u) { $chyba = 'Účastník nenalezen.'; $a = 'prehled'; }
    else {
        $st = $pdo->prepare('SELECT * FROM registrace WHERE ucastnik_id = ? ORDER BY rocnik DESC'); $st->execute([$uid]);
        $detail_reg = $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

$stavy_barvy = ['nová'=>'#f6c344','potvrzená'=>'#4f8ef6','zaplacená'=>'#3bb273','zrušená'=>'#d9534f'];
?><!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Administrace — MEZI SMĚRY</title>
<meta name="robots" content="noindex,nofollow">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500&display=swap" rel="stylesheet">
<style>
:root{--bg:#F4F4F4;--pink:#FFB3C1;--blue:#0027BA;--blue-dark:#002099;--navy:#000A32;--radius:16px;--side:225px}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:"Space Grotesk",sans-serif;background:var(--bg);color:#1a1a2e;font-size:15px;min-height:100vh}
a{color:var(--blue)}
/* ---------- levé menu ---------- */
.side{position:fixed;left:0;top:0;bottom:0;width:var(--side);background:var(--blue);color:var(--pink);display:flex;flex-direction:column;padding:22px 14px;z-index:10}
.side .logo{font-size:19px;letter-spacing:-.03em;text-transform:uppercase;color:var(--pink);text-decoration:none;font-weight:500;padding:0 10px 18px;border-bottom:1px solid rgba(255,179,193,.25);margin-bottom:14px}
.side .logo small{display:block;font-size:10.5px;letter-spacing:.14em;opacity:.65;margin-top:4px}
.side nav{display:flex;flex-direction:column;gap:3px;flex:1}
.side nav a{color:var(--pink);text-decoration:none;font-size:13.5px;letter-spacing:.03em;padding:11px 12px;border-radius:10px;display:flex;align-items:center;gap:10px}
.side nav a .ik{opacity:.8}
.side nav a.akt .ik{opacity:1}
.ik{flex:none;vertical-align:-2px}
.pikt{color:#8a8aa0;margin-left:4px}
.side nav a.akt{background:var(--pink);color:var(--blue);font-weight:500}
.side nav a:hover:not(.akt){background:rgba(255,179,193,.14)}
.side .kdo{font-size:12px;opacity:.85;padding:12px 10px 0;border-top:1px solid rgba(255,179,193,.25);line-height:1.8}
.side .kdo a{color:var(--pink)}
.obsah{margin-left:var(--side);padding:28px 30px;max-width:1240px}
@media(max-width:900px){
  .side{position:static;width:auto;flex-direction:row;align-items:center;gap:10px;padding:10px 14px;flex-wrap:wrap}
  .side .logo{border:0;padding:0 8px;margin:0}
  .side .logo small{display:none}
  .side nav{flex-direction:row;flex-wrap:wrap}
  .side nav a{padding:8px 11px}
  .side .kdo{border:0;padding:0;margin-left:auto}
  .obsah{margin:0;padding:16px}
  .skryt-mobil{display:none}
}
/* ---------- obsah ---------- */
h1{font-weight:400;text-transform:uppercase;letter-spacing:-.04em;font-size:28px;color:var(--blue);margin-bottom:16px}
h2.mensi{font-weight:500;font-size:15px;text-transform:uppercase;letter-spacing:.05em;color:var(--blue);margin-bottom:14px}
.karta{background:#fff;border-radius:var(--radius);padding:22px;margin-bottom:16px;box-shadow:0 1px 4px rgba(0,10,50,.06)}
table{width:100%;border-collapse:collapse;font-size:13.5px}
th{text-align:left;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#777;padding:8px 10px;border-bottom:2px solid #eee;white-space:nowrap}
td{padding:9px 10px;border-bottom:1px solid #f0f0f3;vertical-align:middle}
tr:hover td{background:#fafafe}
.stitek{display:inline-block;color:#fff;border-radius:999px;padding:2px 10px;font-size:11.5px}
.op{display:inline-block;background:var(--pink);color:var(--blue);border-radius:999px;padding:2px 9px;font-size:11.5px;font-weight:500}
.filtry{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:16px;background:#fff;border-radius:var(--radius);padding:14px 16px;box-shadow:0 1px 4px rgba(0,10,50,.06)}
.filtry .pocet{font-size:12.5px;color:#888;margin-left:4px}
input,select,textarea{font-family:inherit;font-size:14px;padding:10px 12px;border:1px solid #d8d8e2;border-radius:10px;background:#fff}
input:focus,select:focus,textarea:focus{outline:none;border-color:var(--blue)}
select{appearance:none;-webkit-appearance:none;padding-right:34px;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8'%3E%3Cpath d='M1 1.5l5 5 5-5' fill='none' stroke='%230027BA' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;background-size:12px 8px;cursor:pointer}
select.stav-pill{padding:4px 24px 4px 10px;font-size:12px;border-radius:999px;color:#fff;border:0;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='7'%3E%3Cpath d='M1 1l4 4 4-4' fill='none' stroke='%23ffffff' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");background-position:right 8px center;background-size:10px 7px}
.btn{display:inline-block;background:var(--blue);color:var(--pink);border:0;border-radius:999px;padding:11px 20px;font-family:inherit;font-size:13px;text-transform:uppercase;letter-spacing:.03em;cursor:pointer;text-decoration:none}
.btn:hover{background:var(--blue-dark)}
.btn2{background:transparent;color:var(--blue);border:1px solid var(--blue)}
.btn2:hover{background:var(--blue);color:var(--pink)}
.btn-mini{font-size:11px;padding:5px 10px}
.ok,.err{border-radius:10px;padding:13px 16px;margin-bottom:14px}
.ok{background:#d9f2e4;color:#0a5c35}.err{background:#ffe1e1;color:#8f1d1d}
.mrizka{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:16px}
.dlazdice{background:var(--blue);color:var(--pink);border-radius:var(--radius);padding:16px 18px}
.dlazdice b{display:block;font-size:30px;font-weight:400;letter-spacing:-.04em}
.dlazdice span{font-size:11.5px;text-transform:uppercase;letter-spacing:.05em;opacity:.75}
form.inline{display:inline}
label.b{display:block;font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#666;margin:12px 0 6px}
.radek{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}
.pozn{font-size:12.5px;color:#888;margin-top:8px}
.login{max-width:420px;margin:60px auto}
code{background:#eef;padding:2px 6px;border-radius:6px;font-size:12.5px}
.drobky{font-size:13px;margin-bottom:14px}
.drobky a{text-decoration:none}
.udaj{font-size:13px;color:#666}
.udaj b{color:#1a1a2e;font-weight:500}
.reg-hlava{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:6px}
.reg-hlava .rocnik-t{font-size:18px;color:var(--blue);text-transform:uppercase;letter-spacing:-.02em}
details.fakt{margin-top:10px;border-top:1px dashed #e4e4ec;padding-top:10px}
details.fakt summary{cursor:pointer;font-size:13px;color:var(--blue);user-select:none}
.jmeno-odkaz{text-decoration:none;font-weight:500}
.jmeno-odkaz:hover{text-decoration:underline}
</style>
</head>
<body>

<?php if ($a === 'setup'): ?>
<div class="obsah" style="margin:0 auto">
<div class="login">
  <div class="karta">
    <h1>První spuštění</h1>
    <p style="margin-bottom:14px">Vytvořte si první správcovský účet administrace registrací MEZI SMĚRY.</p>
    <?php if ($chyba): ?><div class="err"><?=e($chyba)?></div><?php endif; ?>
    <form method="post" action="?a=setup">
      <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
      <label class="b">Jméno</label><input type="text" name="jmeno" style="width:100%">
      <label class="b">E-mail</label><input type="email" name="email" required style="width:100%">
      <label class="b">Heslo (min. 10 znaků)</label><input type="password" name="heslo" required style="width:100%">
      <label class="b">Heslo znovu</label><input type="password" name="heslo2" required style="width:100%">
      <p style="margin-top:16px"><button class="btn">Vytvořit účet</button></p>
    </form>
  </div>
</div>
</div>

<?php elseif (!$admin): ?>
<div class="obsah" style="margin:0 auto">
<div class="login">
  <div class="karta">
    <h1>Přihlášení</h1>
    <?php if ($chyba): ?><div class="err"><?=e($chyba)?></div><?php endif; ?>
    <form method="post" action="?a=login">
      <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
      <label class="b">E-mail</label><input type="email" name="email" required style="width:100%">
      <label class="b">Heslo</label><input type="password" name="heslo" required style="width:100%">
      <p style="margin-top:16px"><button class="btn">Přihlásit se</button></p>
    </form>
  </div>
</div>
</div>

<?php else: ?>
<aside class="side">
  <a class="logo" href="?a=prehled">MEZI/SMĚRY<small>ADMINISTRACE REGISTRACÍ</small></a>
  <nav>
    <a href="?a=prehled" class="<?= in_array($a, ['prehled','detail'], true)?'akt':'' ?>"><?=ikona('ucastnici')?> Účastníci</a>
    <a href="?a=opakovani" class="<?= $a==='opakovani'?'akt':'' ?>"><?=ikona('opakovani')?> Opakovaní</a>
    <a href="?a=pridat" class="<?= $a==='pridat'?'akt':'' ?>"><?=ikona('pridat')?> Přidat ručně</a>
    <a href="?a=import" class="<?= $a==='import'?'akt':'' ?>"><?=ikona('import')?> Import</a>
    <a href="?a=spravci" class="<?= $a==='spravci'?'akt':'' ?>"><?=ikona('pristupy')?> Přístupy</a>
    <a href="?a=system" class="<?= $a==='system'?'akt':'' ?>"><?=ikona('system')?> Systém</a>
  </nav>
  <div class="kdo">
    <?=e($admin['jmeno'] !== '' ? $admin['jmeno'] : $admin['email'])?><br>
    <a href="?a=heslo">změna hesla</a> · <a href="?a=logout">odhlásit</a>
  </div>
</aside>

<main class="obsah">
  <?php if ($zprava): ?><div class="ok"><?=e($zprava)?></div><?php endif; ?>
  <?php if ($chyba): ?><div class="err"><?=e($chyba)?></div><?php endif; ?>

  <?php if ($a === 'prehled'): ?>
    <h1>Účastníci</h1>

    <?php $seznam = nacti_registrace($pdo, $vybrany_rocnik, $vybrany_stav, $hledat); ?>
    <form class="filtry" method="get" action="">
      <input type="hidden" name="a" value="prehled">
      <select name="rocnik" onchange="this.form.submit()">
        <option value="">Všechny ročníky</option>
        <?php foreach ($rocniky as $r): ?><option value="<?=e($r)?>" <?= $vybrany_rocnik===$r?'selected':'' ?>>Ročník <?=e($r)?></option><?php endforeach; ?>
      </select>
      <select name="stav" onchange="this.form.submit()">
        <option value="">Všechny stavy</option>
        <?php foreach ($stavy as $s): ?><option value="<?=$s?>" <?= $vybrany_stav===$s?'selected':'' ?>><?=$s?></option><?php endforeach; ?>
      </select>
      <input type="text" name="q" value="<?=e($hledat)?>" placeholder="Hledat jméno / e-mail / telefon…">
      <button class="btn btn2 btn-mini" type="submit">Hledat</button>
      <?php if ($vybrany_rocnik || $vybrany_stav || $hledat): ?><a class="btn-mini" style="font-size:12px" href="?a=prehled">✕ zrušit filtr</a><?php endif; ?>
      <span class="pocet"><?=count($seznam)?> záznamů</span>
      <a class="btn btn-mini" style="margin-left:auto" href="?a=export&rocnik=<?=e($vybrany_rocnik)?>"><?=ikona('stazeni',13)?> Export CSV<?= $vybrany_rocnik ? ' ('.e($vybrany_rocnik).')' : '' ?></a>
    </form>

    <?php
      $celkem = (int)$pdo->query('SELECT COUNT(*) FROM registrace')->fetchColumn();
      $aktualni = $pdo->prepare('SELECT COUNT(*) FROM registrace WHERE rocnik = ?');
      $aktualni->execute([AKTUALNI_ROCNIK]);
      $aktualni = (int)$aktualni->fetchColumn();
      $kontaktu = (int)$pdo->query('SELECT COUNT(*) FROM ucastnici')->fetchColumn();
      $vraceji = (int)$pdo->query('SELECT COUNT(*) FROM (SELECT ucastnik_id FROM registrace GROUP BY ucastnik_id HAVING COUNT(*) > 1)')->fetchColumn();
      $osob = $pdo->prepare('SELECT COALESCE(SUM(pocet_osob),0) FROM registrace WHERE rocnik = ? AND stav != ?');
      $osob->execute([AKTUALNI_ROCNIK, 'zrušená']);
      $osob = (int)$osob->fetchColumn();
    ?>
    <div class="mrizka">
      <div class="dlazdice"><b><?=$aktualni?></b><span>registrací — ročník <?=e(AKTUALNI_ROCNIK)?></span></div>
      <div class="dlazdice"><b><?=$osob?></b><span>osob — ročník <?=e(AKTUALNI_ROCNIK)?></span></div>
      <div class="dlazdice"><b><?=$celkem?></b><span>registrací celkem</span></div>
      <div class="dlazdice"><b><?=$kontaktu?></b><span>kontaktů v databázi</span></div>
      <div class="dlazdice"><b><?=$vraceji?></b><span>vracejících se</span></div>
    </div>

    <div class="karta">
      <table>
        <tr><th>Jméno</th><th>E-mail</th><th class="skryt-mobil">Telefon</th><th>Osob</th><th>Ročník</th><th>Stav</th><th class="skryt-mobil">Účasti</th><th class="skryt-mobil">Vytvořeno</th><th></th></tr>
        <?php foreach ($seznam as $r): ?>
        <tr>
          <td><a class="jmeno-odkaz" href="?a=detail&uid=<?=$r['uid']?>"><?=e(trim($r['titul'].' '.$r['jmeno'].' '.$r['prijmeni']))?></a><?= $r['fakt_ico'] || $r['fakt_nazev'] ? ' <span class="pikt" title="Má fakturační údaje">'.ikona('faktura',12).'</span>' : '' ?><?= !empty($r['ubytovani']) ? ' <span class="pikt" title="Zájem o ubytování">'.ikona('postel',13).'</span>' : '' ?></td>
          <td><a href="mailto:<?=e($r['email'])?>"><?=e($r['email'])?></a></td>
          <td class="skryt-mobil"><?=e($r['telefon'])?></td>
          <td><?= (int)$r['pocet_osob'] > 1 ? '<span class="op">'.(int)$r['pocet_osob'].'</span>' : '1' ?></td>
          <td><?=e($r['rocnik'])?></td>
          <td>
            <form class="inline" method="post" action="?a=stav">
              <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
              <input type="hidden" name="id" value="<?=$r['id']?>">
              <input type="hidden" name="zpet_rocnik" value="<?=e($vybrany_rocnik)?>">
              <input type="hidden" name="zpet_stav" value="<?=e($vybrany_stav)?>">
              <input type="hidden" name="zpet_q" value="<?=e($hledat)?>">
              <select name="stav" class="stav-pill" onchange="this.form.submit()" style="background-color:<?=$stavy_barvy[$r['stav']]??'#999'?>">
                <?php foreach ($stavy as $s): ?>
                  <option value="<?=$s?>" <?= $r['stav']===$s?'selected':'' ?>><?=$s?></option>
                <?php endforeach; ?>
              </select>
            </form>
          </td>
          <td class="skryt-mobil"><?= $r['pocet_rocniku'] > 1 ? '<span class="op">'.$r['pocet_rocniku'].'×</span>' : '1×' ?></td>
          <td class="skryt-mobil" style="white-space:nowrap"><?=e(substr($r['vytvoreno'],0,16))?></td>
          <td style="white-space:nowrap">
            <a class="btn btn2 btn-mini" href="?a=detail&uid=<?=$r['uid']?>">detail</a>
            <form class="inline" method="post" action="?a=smazat" onsubmit="return confirm('Smazat registraci <?=e($r['email'])?> (<?=e($r['rocnik'])?>)?')">
              <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
              <input type="hidden" name="id" value="<?=$r['id']?>">
              <input type="hidden" name="zpet_rocnik" value="<?=e($vybrany_rocnik)?>">
              <input type="hidden" name="zpet_stav" value="<?=e($vybrany_stav)?>">
              <input type="hidden" name="zpet_q" value="<?=e($hledat)?>">
              <button class="btn btn2 btn-mini" style="border-color:#d9534f;color:#d9534f">✕</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$seznam): ?><tr><td colspan="9" style="color:#888;padding:22px 10px">Nic nenalezeno — upravte filtr.</td></tr><?php endif; ?>
      </table>
      <p class="pozn"><?=ikona('faktura',12)?> = má fakturační údaje · <?=ikona('postel',13)?> = zájem o ubytování · kliknutím na jméno otevřete detail účastníka s historií a fakturačními údaji.</p>
    </div>

  <?php elseif ($a === 'detail' && $detail_u): ?>
    <p class="drobky"><a href="?a=prehled">← zpět na účastníky</a></p>
    <h1><?=e(trim($detail_u['titul'].' '.$detail_u['jmeno'].' '.$detail_u['prijmeni']))?>
      <?php if (count($detail_reg) > 1): ?><span class="op" style="vertical-align:middle;font-size:13px"><?=count($detail_reg)?>× účast</span><?php endif; ?>
    </h1>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(330px,1fr));gap:16px;align-items:start">
      <div class="karta">
        <h2 class="mensi">Kontaktní údaje</h2>
        <form method="post" action="?a=ucastnik-uloz">
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
          <input type="hidden" name="uid" value="<?=$detail_u['id']?>">
          <div class="radek">
            <div><label class="b">Titul</label><input type="text" name="titul" value="<?=e($detail_u['titul'])?>" style="width:100%"></div>
            <div><label class="b">Jméno *</label><input type="text" name="jmeno" value="<?=e($detail_u['jmeno'])?>" required style="width:100%"></div>
            <div><label class="b">Příjmení *</label><input type="text" name="prijmeni" value="<?=e($detail_u['prijmeni'])?>" required style="width:100%"></div>
          </div>
          <div class="radek">
            <div><label class="b">E-mail *</label><input type="email" name="email" value="<?=e($detail_u['email'])?>" required style="width:100%"></div>
            <div><label class="b">Telefon</label><input type="text" name="telefon" value="<?=e($detail_u['telefon'])?>" style="width:100%"></div>
          </div>
          <div class="radek">
            <div><label class="b">Specializace / odbornost</label><input type="text" name="specializace" value="<?=e($detail_u['specializace'])?>" style="width:100%"></div>
            <div><label class="b">Evidenční číslo ČLK</label><input type="text" name="clk" value="<?=e($detail_u['clk'] ?? '')?>" style="width:100%"></div>
          </div>
          <label class="b">Interní poznámka (účastník ji nevidí)</label>
          <textarea name="poznamka" rows="3" style="width:100%"><?=e($detail_u['poznamka'])?></textarea>
          <p style="margin-top:14px"><button class="btn">Uložit údaje</button></p>
        </form>
        <p class="pozn">V databázi od: <?=e(substr((string)$detail_u['vytvoreno'],0,16))?> · <a href="mailto:<?=e($detail_u['email'])?>">napsat e-mail</a></p>
      </div>

      <div>
        <?php foreach ($detail_reg as $reg): ?>
        <div class="karta">
          <div class="reg-hlava">
            <span class="rocnik-t">Ročník <?=e($reg['rocnik'])?></span>
            <span class="stitek" style="background:<?=$stavy_barvy[$reg['stav']]??'#999'?>"><?=e($reg['stav'])?></span>
            <span class="udaj">zdroj: <b><?=e($reg['zdroj'])?></b></span>
            <span class="udaj">registrováno: <b><?=e(substr((string)$reg['vytvoreno'],0,16))?></b></span>
            <form class="inline" method="post" action="?a=smazat" style="margin-left:auto"
                  onsubmit="return confirm('Smazat registraci na ročník <?=e($reg['rocnik'])?>?')">
              <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
              <input type="hidden" name="id" value="<?=$reg['id']?>">
              <input type="hidden" name="zpet_uid" value="<?=$detail_u['id']?>">
              <button class="btn btn2 btn-mini" style="border-color:#d9534f;color:#d9534f">✕ smazat</button>
            </form>
          </div>
          <form class="inline" method="post" action="?a=stav">
            <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
            <input type="hidden" name="id" value="<?=$reg['id']?>">
            <input type="hidden" name="zpet_uid" value="<?=$detail_u['id']?>">
            <label class="b" style="display:inline-block;margin-right:8px">Stav</label>
            <select name="stav" onchange="this.form.submit()">
              <?php foreach ($stavy as $s): ?><option value="<?=$s?>" <?= $reg['stav']===$s?'selected':'' ?>><?=$s?></option><?php endforeach; ?>
            </select>
          </form>

          <form method="post" action="?a=registrace-uloz">
            <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
            <input type="hidden" name="id" value="<?=$reg['id']?>">
            <input type="hidden" name="uid" value="<?=$detail_u['id']?>">
            <div class="radek">
              <div><label class="b">Počet osob</label><input type="number" name="pocet_osob" value="<?=(int)$reg['pocet_osob']?>" min="1" max="10" style="width:100%"></div>
              <div><label class="b">Poplatek</label>
                <select name="poplatek" style="width:100%">
                  <option value="" <?= ($reg['poplatek'] ?? '')===''?'selected':'' ?>>— neurčeno —</option>
                  <option value="časná" <?= ($reg['poplatek'] ?? '')==='časná'?'selected':'' ?>>časná (4 500 Kč)</option>
                  <option value="pozdní" <?= ($reg['poplatek'] ?? '')==='pozdní'?'selected':'' ?>>pozdní (5 500 Kč)</option>
                </select></div>
              <div><label class="b">Cena (uloženo při přijetí)</label>
                <input type="text" value="<?= $reg['cena_celkem'] !== null ? e(kc((int)$reg['cena_za_osobu']) . ' / os. · celkem ' . kc((int)$reg['cena_celkem'])) : '—' ?>" disabled style="width:100%;background:#f6f6fa" title="Uložená částka z okamžiku přijetí přihlášky — podklad pro fakturaci"></div>
              <div><label class="b">Číslo faktury</label><input type="text" value="<?=e($reg['cislo_faktury'])?>" disabled style="width:100%;background:#f6f6fa" title="Doplní se automaticky při fakturaci"></div>
            </div>
            <label class="b" style="display:flex;align-items:center;gap:8px;text-transform:none;letter-spacing:0;font-size:13.5px;color:#1a1a2e">
              <input type="checkbox" name="ubytovani" value="1" <?= !empty($reg['ubytovani']) ? 'checked' : '' ?>>
              <?=ikona('postel',13)?> Zájem o ubytování (kontaktuje Josef Pokorný, pokorny@4educa.cz)
            </label>
            <details class="fakt" <?= ($reg['fakt_nazev'] || $reg['fakt_ico'] || $reg['fakt_dic'] || $reg['fakt_adresa']) ? 'open' : '' ?>>
              <summary><?=ikona('faktura',12)?> Fakturační údaje<?= ($reg['fakt_nazev'] || $reg['fakt_ico']) ? ': ' . e(trim($reg['fakt_nazev'] . ' ' . ($reg['fakt_ico'] ? '(IČO ' . $reg['fakt_ico'] . ')' : ''))) : ' — nevyplněno' ?></summary>
              <div class="radek">
                <div><label class="b">Název / jméno</label><input type="text" name="fakt_nazev" value="<?=e($reg['fakt_nazev'])?>" style="width:100%"></div>
                <div><label class="b">IČO</label><input type="text" name="fakt_ico" value="<?=e($reg['fakt_ico'])?>" style="width:100%"></div>
              </div>
              <div class="radek">
                <div><label class="b">DIČ</label><input type="text" name="fakt_dic" value="<?=e($reg['fakt_dic'])?>" style="width:100%"></div>
                <div><label class="b">Adresa</label><input type="text" name="fakt_adresa" value="<?=e($reg['fakt_adresa'])?>" style="width:100%"></div>
              </div>
            </details>
            <label class="b">Poznámka k registraci</label>
            <textarea name="poznamka" rows="2" style="width:100%"><?=e($reg['poznamka'])?></textarea>
            <p style="margin-top:12px"><button class="btn btn2">Uložit registraci</button></p>
          </form>
        </div>
        <?php endforeach; ?>

        <div class="karta">
          <h2 class="mensi">Přidat registraci na další ročník</h2>
          <form method="post" action="?a=pridat">
            <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
            <input type="hidden" name="email" value="<?=e($detail_u['email'])?>">
            <input type="hidden" name="titul" value="<?=e($detail_u['titul'])?>">
            <input type="hidden" name="jmeno" value="<?=e($detail_u['jmeno'])?>">
            <input type="hidden" name="prijmeni" value="<?=e($detail_u['prijmeni'])?>">
            <input type="hidden" name="telefon" value="<?=e($detail_u['telefon'])?>">
            <input type="hidden" name="specializace" value="<?=e($detail_u['specializace'])?>">
            <div class="radek" style="align-items:end">
              <div><label class="b">Ročník</label>
                <select name="rocnik" style="width:100%"><?php foreach ($rocniky as $r): ?><option <?= $r===AKTUALNI_ROCNIK?'selected':'' ?>><?=e($r)?></option><?php endforeach; ?></select></div>
              <div><label class="b">Počet osob</label><input type="number" name="pocet_osob" value="1" min="1" max="10" style="width:100%"></div>
              <div><button class="btn" style="width:100%">Přidat</button></div>
            </div>
          </form>
        </div>
      </div>
    </div>

  <?php elseif ($a === 'opakovani'): ?>
    <h1>Opakovaní účastníci</h1>
    <div class="karta">
      <table>
        <tr><th>Jméno</th><th>E-mail</th><th>Počet účastí</th><th>Ročníky</th><th></th></tr>
        <?php
        $st = $pdo->query("SELECT u.id uid,u.titul,u.jmeno,u.prijmeni,u.email,COUNT(*) pocet,GROUP_CONCAT(r.rocnik, ', ') rocniky
                           FROM registrace r JOIN ucastnici u ON u.id=r.ucastnik_id
                           GROUP BY u.id HAVING COUNT(*) > 1 ORDER BY pocet DESC, u.prijmeni");
        foreach ($st as $r): ?>
        <tr>
          <td><a class="jmeno-odkaz" href="?a=detail&uid=<?=$r['uid']?>"><?=e(trim($r['titul'].' '.$r['jmeno'].' '.$r['prijmeni']))?></a></td>
          <td><a href="mailto:<?=e($r['email'])?>"><?=e($r['email'])?></a></td>
          <td><span class="op"><?=$r['pocet']?>×</span></td>
          <td><?=e($r['rocniky'])?></td>
          <td><a class="btn btn2 btn-mini" href="?a=detail&uid=<?=$r['uid']?>">detail</a></td>
        </tr>
        <?php endforeach; ?>
      </table>
      <p class="pozn">Účastníci se dvěma a více ročníky — ideální cílová skupina pro e-mail o novém ročníku.</p>
    </div>

  <?php elseif ($a === 'pridat'): ?>
    <h1>Přidat účastníka ručně</h1>
    <div class="karta">
      <form method="post" action="?a=pridat">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
        <div class="radek">
          <div><label class="b">Titul</label><input type="text" name="titul" style="width:100%"></div>
          <div><label class="b">Jméno *</label><input type="text" name="jmeno" required style="width:100%"></div>
          <div><label class="b">Příjmení *</label><input type="text" name="prijmeni" required style="width:100%"></div>
        </div>
        <div class="radek">
          <div><label class="b">E-mail *</label><input type="email" name="email" required style="width:100%"></div>
          <div><label class="b">Telefon</label><input type="text" name="telefon" style="width:100%"></div>
          <div><label class="b">Specializace</label><input type="text" name="specializace" style="width:100%"></div>
        </div>
        <div class="radek">
          <div><label class="b">Ročník</label>
          <select name="rocnik" style="width:100%"><?php foreach ($rocniky as $r): ?><option <?= $r===AKTUALNI_ROCNIK?'selected':'' ?>><?=e($r)?></option><?php endforeach; ?><option>2025</option><option>2026</option></select></div>
          <div><label class="b">Počet osob</label><input type="number" name="pocet_osob" value="1" min="1" max="10" style="width:100%"></div>
        </div>
        <p style="margin-top:16px"><button class="btn">Uložit registraci</button></p>
        <p class="pozn">Potvrzovací e-mail se při ručním přidání neposílá — hodí se pro telefonické přihlášky. Fakturační údaje doplníte v detailu účastníka.</p>
      </form>
    </div>

  <?php elseif ($a === 'import'): ?>
    <h1>Import účastníků</h1>
    <div class="karta">
      <form method="post" action="?a=import" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
        <label class="b">Ročník, ke kterému se import vztahuje</label>
        <select name="rocnik"><option>2025</option><option>2026</option><option selected><?=e(AKTUALNI_ROCNIK)?></option></select>
        <label class="b">CSV soubor</label>
        <input type="file" name="soubor" accept=".csv,.txt">
        <label class="b">… nebo vložte data sem</label>
        <textarea name="data" rows="8" style="width:100%" placeholder="email;titul;jmeno;prijmeni;telefon
jan.novak@email.cz;MUDr.;Jan;Novák;+420601234567"></textarea>
        <p style="margin-top:16px"><button class="btn">Importovat</button></p>
        <p class="pozn">Formát: <code>email;titul;jmeno;prijmeni;telefon</code> (oddělovač ; nebo ,). Duplicitní e-maily se nespojují dvakrát — u existujících kontaktů se jen přidá ročník. Importované registrace dostanou stav „potvrzená“ a zdroj „import“.</p>
      </form>
    </div>

  <?php elseif ($a === 'spravci'): ?>
    <h1>Přístupy do administrace</h1>
    <div class="karta">
      <table>
        <tr><th>Jméno</th><th>E-mail</th><th>Vytvořeno</th><th></th></tr>
        <?php foreach ($pdo->query('SELECT * FROM admini ORDER BY id') as $u): ?>
        <tr>
          <td><?=e($u['jmeno'])?></td>
          <td><?=e($u['email'])?></td>
          <td><?=e(substr($u['vytvoreno'],0,16))?></td>
          <td>
            <?php if ((int)$u['id'] !== (int)$admin['id']): ?>
            <form class="inline" method="post" action="?a=spravci-smazat" onsubmit="return confirm('Smazat přístup <?=e($u['email'])?>?')">
              <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
              <input type="hidden" name="id" value="<?=$u['id']?>">
              <button class="btn btn2 btn-mini" style="border-color:#d9534f;color:#d9534f">smazat</button>
            </form>
            <?php else: ?><span class="pozn">(vy)</span><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
    <div class="karta">
      <h2 class="mensi">Nový přístup (majitelé, agentura…)</h2>
      <form method="post" action="?a=spravci-pridat">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
        <div class="radek">
          <div><label class="b">Jméno</label><input type="text" name="jmeno" style="width:100%"></div>
          <div><label class="b">E-mail *</label><input type="email" name="email" required style="width:100%"></div>
          <div><label class="b">Dočasné heslo * (min. 10 znaků)</label><input type="text" name="heslo" required style="width:100%"></div>
        </div>
        <p style="margin-top:16px"><button class="btn">Vytvořit přístup</button></p>
        <p class="pozn">Heslo předejte bezpečnou cestou (ne e-mailem společně s adresou administrace). Nový uživatel si ho může změnit v „změna hesla“.</p>
      </form>
    </div>

  <?php elseif ($a === 'system'): ?>
    <h1>Systém</h1>
    <div class="karta">
      <h2 class="mensi">Verze souborů na serveru</h2>
      <table style="margin-bottom:18px">
        <tr><th>Soubor</th><th>Naposledy změněn</th><th>Velikost</th></tr>
        <?php $koren = dirname(__DIR__); foreach (AKTUALIZOVATELNE as $s): $p = $koren . '/' . $s; ?>
        <tr>
          <td><code><?=e($s)?></code></td>
          <td><?= file_exists($p) ? e(date('j. n. Y H:i', (int)filemtime($p))) : '<span style="color:#d9534f">chybí!</span>' ?></td>
          <td><?= file_exists($p) ? number_format((float)filesize($p), 0, ',', ' ') . ' B' : '—' ?></td>
        </tr>
        <?php endforeach; ?>
      </table>
      <form method="post" action="?a=aktualizovat" onsubmit="return confirm('Stáhnout a nasadit aktuální verzi registračního systému z GitHubu?')">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
        <button class="btn"><?=ikona('stazeni',13)?> Aktualizovat z GitHubu</button>
      </form>
      <p class="pozn">Stáhne nejnovější verzi souborů z repozitáře <code>jtomoszek/mezi-smery</code> (větev main, složka <code>_hosting/registrace</code>) a přepíše je na serveru.
      Databáze registrací ve složce <code>data/</code> se aktualizace nijak nedotkne. Pokud stažení nebo kontrola kteréhokoli souboru selže, nezmění se nic.</p>
    </div>

  <?php elseif ($a === 'heslo'): ?>
    <h1>Změna hesla</h1>
    <div class="karta" style="max-width:420px">
      <form method="post" action="?a=heslo">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
        <label class="b">Nové heslo (min. 10 znaků)</label><input type="password" name="heslo" required style="width:100%">
        <label class="b">Nové heslo znovu</label><input type="password" name="heslo2" required style="width:100%">
        <p style="margin-top:16px"><button class="btn">Změnit heslo</button></p>
      </form>
    </div>
  <?php endif; ?>
</main>
<?php endif; ?>
</body>
</html>
