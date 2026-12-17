<?php
/**
 * MEZI SMĚRY — registrační systém
 * Sdílená knihovna: konfigurace, DB (SQLite), auth, pomocné funkce.
 */

declare(strict_types=1);

date_default_timezone_set('Europe/Prague');

// ---------- Konfigurace ----------
const AKTUALNI_ROCNIK   = '2027';
const NAZEV_AKCE        = 'MEZI SMĚRY 3';
const TERMIN_AKCE       = '19.–20. 3. 2027';
const MISTO_AKCE        = 'Ibis Styles Relax, Rožnov pod Radhoštěm';
const MAIL_ORGANIZATOR  = 'vanek@4educa.cz';
const MAIL_ORGANIZATOR2 = 'pokorny@4educa.cz';
const MAIL_UBYTOVANI    = 'pokorny@4educa.cz';   // kontakt pro ubytování (Josef Pokorný)
const MAIL_FROM         = 'registrace@mezismery.cz';
const WEB_URL           = 'https://mezismery.cz';
const CENA_VCAS         = '4 500 Kč (časná registrace do 5. 3. 2027)';
const CENA_POZDE        = '5 500 Kč (pozdní registrace od 6. 3. 2027)';
const DATUM_CASNA_DO    = '2027-03-05';          // poslední den časné registrace (včetně, Europe/Prague)
const CENA_CASNA_KC     = 4500;
const CENA_POZDNI_KC    = 5500;

/** Jednotková cena za osobu podle data přijetí přihlášky (Europe/Prague). */
function cena_za_osobu(string $datum = ''): int {
    $d = $datum !== '' ? $datum : date('Y-m-d');
    return ($d <= DATUM_CASNA_DO) ? CENA_CASNA_KC : CENA_POZDNI_KC;
}

/** Typ poplatku ('časná' / 'pozdní') podle data přijetí přihlášky. */
function typ_poplatku(string $datum = ''): string {
    $d = $datum !== '' ? $datum : date('Y-m-d');
    return ($d <= DATUM_CASNA_DO) ? 'časná' : 'pozdní';
}
// zdroj pro tlačítko „Aktualizovat z GitHubu" v administraci
const GITHUB_RAW        = 'https://raw.githubusercontent.com/jtomoszek/mezi-smery/main/_hosting/registrace/';
const AKTUALIZOVATELNE  = ['index.php', 'inc/lib.php', 'admin/index.php'];

// ---------- DB ----------
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dir = __DIR__ . '/../data';
        if (!is_dir($dir)) { mkdir($dir, 0775, true); }
        // ochrana dat: .htaccess
        $ht = $dir . '/.htaccess';
        if (!file_exists($ht)) {
            file_put_contents($ht, "Require all denied\nDeny from all\n");
        }
        $pdo = new PDO('sqlite:' . $dir . '/registrace.sqlite');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA foreign_keys = ON');
        init_schema($pdo);
    }
    return $pdo;
}

function init_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS ucastnici (
        id INTEGER PRIMARY KEY,
        email TEXT UNIQUE NOT NULL COLLATE NOCASE,
        titul TEXT DEFAULT '',
        jmeno TEXT NOT NULL,
        prijmeni TEXT NOT NULL,
        telefon TEXT DEFAULT '',
        specializace TEXT DEFAULT '',
        clk TEXT DEFAULT '',               -- evidenční číslo ČLK
        poznamka TEXT DEFAULT '',
        vytvoreno TEXT DEFAULT (datetime('now','localtime'))
    )");
    try { $pdo->exec("ALTER TABLE ucastnici ADD COLUMN clk TEXT DEFAULT ''"); } catch (PDOException $ex) { /* sloupec už existuje */ }
    $pdo->exec("CREATE TABLE IF NOT EXISTS registrace (
        id INTEGER PRIMARY KEY,
        ucastnik_id INTEGER NOT NULL REFERENCES ucastnici(id) ON DELETE CASCADE,
        rocnik TEXT NOT NULL,
        stav TEXT DEFAULT 'nová',          -- nová / potvrzená / zaplacená / zrušená
        zdroj TEXT DEFAULT 'web',          -- web / manuálně / import
        fakt_nazev TEXT DEFAULT '',
        fakt_ico TEXT DEFAULT '',
        fakt_dic TEXT DEFAULT '',
        fakt_adresa TEXT DEFAULT '',
        cislo_faktury TEXT DEFAULT '',     -- připraveno pro napojení fakturace
        pocet_osob INTEGER DEFAULT 1,      -- kolik osob přijde (včetně registrovaného)
        poplatek TEXT DEFAULT '',          -- časná / pozdní
        ubytovani INTEGER DEFAULT 0,       -- zájem o ubytování (kontaktuje J. Pokorný)
        cena_za_osobu INTEGER,             -- uložená jednotková cena v Kč (v okamžiku přijetí)
        cena_celkem INTEGER,               -- uložená celková částka v Kč
        poznamka TEXT DEFAULT '',
        vytvoreno TEXT DEFAULT (datetime('now','localtime')),
        UNIQUE(ucastnik_id, rocnik)
    )");
    // migrace existující DB: doplnění novějších sloupců
    try { $pdo->exec("ALTER TABLE registrace ADD COLUMN pocet_osob INTEGER DEFAULT 1"); } catch (PDOException $ex) { /* sloupec už existuje */ }
    try { $pdo->exec("ALTER TABLE registrace ADD COLUMN poplatek TEXT DEFAULT ''"); } catch (PDOException $ex) { /* sloupec už existuje */ }
    try { $pdo->exec("ALTER TABLE registrace ADD COLUMN ubytovani INTEGER DEFAULT 0"); } catch (PDOException $ex) { /* sloupec už existuje */ }
    try { $pdo->exec("ALTER TABLE registrace ADD COLUMN cena_za_osobu INTEGER"); } catch (PDOException $ex) { /* sloupec už existuje */ }
    try { $pdo->exec("ALTER TABLE registrace ADD COLUMN cena_celkem INTEGER"); } catch (PDOException $ex) { /* sloupec už existuje */ }
    $pdo->exec("CREATE TABLE IF NOT EXISTS admini (
        id INTEGER PRIMARY KEY,
        email TEXT UNIQUE NOT NULL COLLATE NOCASE,
        jmeno TEXT DEFAULT '',
        heslo TEXT NOT NULL,
        vytvoreno TEXT DEFAULT (datetime('now','localtime'))
    )");
}

// ---------- Pomocné ----------
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function clean(string $s, int $max = 300): string {
    $s = trim(preg_replace('/[\r\n\t]+/', ' ', $s) ?? '');
    return mb_substr($s, 0, $max);
}

function valid_email(string $s): bool {
    return (bool)filter_var($s, FILTER_VALIDATE_EMAIL);
}

// ---------- CSRF ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['csrf'];
}
function csrf_check(): void {
    if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? null)) {
        http_response_code(400);
        exit('Neplatný požadavek (CSRF).');
    }
}

// ---------- Auth ----------
function session_boot(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        session_start();
    }
}
function admin_logged(): ?array {
    session_boot();
    return $_SESSION['admin'] ?? null;
}
function require_admin(): array {
    $a = admin_logged();
    if (!$a) { header('Location: ?a=login'); exit; }
    return $a;
}

// ---------- E-maily ----------
function posli_mail(string $komu, string $predmet, string $telo, string $replyTo = ''): bool {
    $hlavicky = [
        'From: ' . NAZEV_AKCE . ' <' . MAIL_FROM . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    if ($replyTo && valid_email($replyTo)) { $hlavicky[] = 'Reply-To: ' . $replyTo; }
    $predmet_enc = '=?UTF-8?B?' . base64_encode($predmet) . '?=';
    return @mail($komu, $predmet_enc, $telo, implode("\r\n", $hlavicky));
}

/**
 * HTML e-mail v grafice webu MEZI/SMĚRY (modrá #0027BA, růžová #FFB3C1).
 * $obsah je HTML těla (bez obalu). Vše inline styly kvůli e-mailovým klientům.
 */
function mail_sablona(string $nadpis, string $obsah): string {
    $rok = date('Y');
    return '<!DOCTYPE html>
<html lang="cs">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="margin:0;padding:0;background-color:#F4F4F4;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#F4F4F4;padding:24px 0;">
<tr><td align="center" style="padding:24px 12px;">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;">
    <!-- hlavička -->
    <tr><td style="background-color:#0027BA;border-radius:20px 20px 0 0;padding:36px 36px 30px;text-align:center;">
      <div style="font-family:\'Space Grotesk\',Arial,Helvetica,sans-serif;font-size:26px;font-weight:500;letter-spacing:1px;color:#FFB3C1;">MEZI/SM&#282;RY</div>
      <div style="font-family:\'Space Grotesk\',Arial,Helvetica,sans-serif;font-size:11px;letter-spacing:3px;color:#FFB3C1;opacity:.8;padding-top:10px;">[ KOMUNIKACE / PR&#193;VO / FINANCE / ZDRAV&#205; ]</div>
    </td></tr>
    <!-- nadpis -->
    <tr><td style="background-color:#0027BA;padding:0 36px 36px;text-align:center;">
      <div style="font-family:\'Space Grotesk\',Arial,Helvetica,sans-serif;font-size:30px;line-height:1.15;color:#FFFFFF;text-transform:uppercase;">' . $nadpis . '</div>
    </td></tr>
    <!-- obsah -->
    <tr><td style="background-color:#FFFFFF;padding:36px;font-family:\'Space Grotesk\',Arial,Helvetica,sans-serif;font-size:15px;line-height:1.65;color:#1a1a2e;">
      ' . $obsah . '
    </td></tr>
    <!-- patička -->
    <tr><td style="background-color:#0027BA;border-radius:0 0 20px 20px;padding:24px 36px;text-align:center;">
      <div style="font-family:\'Space Grotesk\',Arial,Helvetica,sans-serif;font-size:13px;color:#FFB3C1;">
        <a href="' . WEB_URL . '" style="color:#FFB3C1;text-decoration:underline;">mezismery.cz</a>
        &nbsp;&middot;&nbsp; ' . e(NAZEV_AKCE) . ' &nbsp;&middot;&nbsp; ' . e(TERMIN_AKCE) . '
      </div>
      <div style="font-family:\'Space Grotesk\',Arial,Helvetica,sans-serif;font-size:11px;color:#FFB3C1;opacity:.6;padding-top:8px;">&copy; ' . $rok . ' 4Education s.r.o.</div>
    </td></tr>
  </table>
</td></tr>
</table>
</body>
</html>';
}

/** Růžový zvýrazněný box do e-mailu (termín, místo, cena…). */
function mail_box(string $html): string {
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:22px 0;"><tr>
      <td style="background-color:#FFB3C1;border-radius:14px;padding:20px 24px;font-family:\'Space Grotesk\',Arial,Helvetica,sans-serif;font-size:15px;line-height:1.7;color:#0027BA;">' . $html . '</td>
    </tr></table>';
}

/** Odeslání HTML e-mailu (šablona webu). */
function posli_mail_html(string $komu, string $predmet, string $nadpis, string $obsah, string $replyTo = ''): bool {
    $hlavicky = [
        'From: ' . NAZEV_AKCE . ' <' . MAIL_FROM . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    if ($replyTo && valid_email($replyTo)) { $hlavicky[] = 'Reply-To: ' . $replyTo; }
    $predmet_enc = '=?UTF-8?B?' . base64_encode($predmet) . '?=';
    return @mail($komu, $predmet_enc, mail_sablona($nadpis, $obsah), implode("\r\n", $hlavicky));
}

// ---------- Aktualizace z GitHubu ----------
/** Stáhne obsah URL (HTTPS). Vrací null při chybě. */
function stahni_url(string $url): ?string {
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT      => 'mezismery-registrace-updater',
        ]);
        $d = curl_exec($c);
        $kod = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        curl_close($c);
        if ($d !== false && $kod === 200 && $d !== '') { return (string)$d; }
        return null;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 25, 'header' => "User-Agent: mezismery-registrace-updater\r\n"]]);
    $d = @file_get_contents($url, false, $ctx);
    return ($d === false || $d === '') ? null : $d;
}

/**
 * Stáhne aktuální verze souborů z GitHubu a atomicky je přepíše.
 * Nejprve stáhne a zkontroluje vše, teprve pak zapisuje. data/ se nedotýká.
 * Vrací ['ok'=>bool, 'zprava'=>string]
 */
function aktualizuj_z_githubu(): array {
    $koren = dirname(__DIR__);
    $nove = [];
    foreach (AKTUALIZOVATELNE as $s) {
        $data = stahni_url(GITHUB_RAW . $s . '?t=' . time());
        if ($data === null) {
            return ['ok' => false, 'zprava' => "Stažení souboru {$s} z GitHubu selhalo — zkuste to za chvíli, nebo nahrajte soubory přes FTP."];
        }
        if (strncmp($data, '<?php', 5) !== 0) {
            return ['ok' => false, 'zprava' => "Soubor {$s} z GitHubu nevypadá jako PHP — aktualizace přerušena, nic nebylo změněno."];
        }
        $nove[$s] = $data;
    }
    $hotovo = [];
    foreach ($nove as $s => $data) {
        $cil = $koren . '/' . $s;
        $tmp = $cil . '.novy';
        if (@file_put_contents($tmp, $data) === false || !@rename($tmp, $cil)) {
            @unlink($tmp);
            return ['ok' => false, 'zprava' => "Zápis souboru {$s} selhal (práva na FTP?). Aktualizováno předtím: " . ($hotovo ? implode(', ', $hotovo) : 'nic') . '.'];
        }
        $hotovo[] = $s;
    }
    return ['ok' => true, 'zprava' => 'Aktualizováno z GitHubu: ' . implode(', ', $hotovo) . '.'];
}

// ---------- Registrace (sdílená logika: web / manuál / import) ----------
/**
 * Založí/aktualizuje účastníka podle e-mailu a přidá registraci na ročník.
 * Vrací ['ok'=>bool, 'duplicitni'=>bool, 'ucastnik_id'=>int]
 */
function zaregistruj(array $u, string $rocnik, string $zdroj, array $fakt = [], int $pocet_osob = 1, array $extra = []): array {
    $pocet_osob = max(1, min(10, $pocet_osob));
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM ucastnici WHERE email = ?');
    $st->execute([$u['email']]);
    $id = $st->fetchColumn();

    if ($id) {
        // doplnit chybějící údaje, nepřepisovat vyplněné novými prázdnými
        $pdo->prepare("UPDATE ucastnici SET
            titul = CASE WHEN :titul != '' THEN :titul ELSE titul END,
            jmeno = CASE WHEN :jmeno != '' THEN :jmeno ELSE jmeno END,
            prijmeni = CASE WHEN :prijmeni != '' THEN :prijmeni ELSE prijmeni END,
            telefon = CASE WHEN :telefon != '' THEN :telefon ELSE telefon END,
            specializace = CASE WHEN :spec != '' THEN :spec ELSE specializace END,
            clk = CASE WHEN :clk != '' THEN :clk ELSE clk END
            WHERE id = :id")->execute([
                ':titul' => $u['titul'], ':jmeno' => $u['jmeno'], ':prijmeni' => $u['prijmeni'],
                ':telefon' => $u['telefon'], ':spec' => $u['specializace'], ':clk' => $u['clk'] ?? '', ':id' => $id]);
    } else {
        $pdo->prepare('INSERT INTO ucastnici (email, titul, jmeno, prijmeni, telefon, specializace, clk)
                       VALUES (?,?,?,?,?,?,?)')
            ->execute([$u['email'], $u['titul'], $u['jmeno'], $u['prijmeni'], $u['telefon'], $u['specializace'], $u['clk'] ?? '']);
        $id = (int)$pdo->lastInsertId();
    }

    // cena se počítá na serveru v okamžiku přijetí a UKLÁDÁ se k registraci;
    // historické ročníky a importy se nepřeceňují
    $cena_os = null; $cena_celkem = null; $poplatek = $extra['poplatek'] ?? '';
    if ($rocnik === AKTUALNI_ROCNIK && $zdroj !== 'import') {
        $cena_os = cena_za_osobu();
        $cena_celkem = $cena_os * $pocet_osob;
        $poplatek = typ_poplatku();
    }

    try {
        $pdo->prepare('INSERT INTO registrace (ucastnik_id, rocnik, zdroj, fakt_nazev, fakt_ico, fakt_dic, fakt_adresa, pocet_osob, poplatek, ubytovani, cena_za_osobu, cena_celkem, stav)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id, $rocnik, $zdroj,
                       $fakt['nazev'] ?? '', $fakt['ico'] ?? '', $fakt['dic'] ?? '', $fakt['adresa'] ?? '',
                       $pocet_osob,
                       $poplatek, (int)($extra['ubytovani'] ?? 0),
                       $cena_os, $cena_celkem,
                       $zdroj === 'import' ? 'potvrzená' : 'nová']);
        $reg_id = (int)$pdo->lastInsertId();
    } catch (PDOException $ex) {
        return ['ok' => true, 'duplicitni' => true, 'ucastnik_id' => (int)$id, 'registrace' => null];
    }
    $st = $pdo->prepare('SELECT * FROM registrace WHERE id = ?');
    $st->execute([$reg_id]);
    return ['ok' => true, 'duplicitni' => false, 'ucastnik_id' => (int)$id, 'registrace' => $st->fetch(PDO::FETCH_ASSOC)];
}

/** Formátování částky v Kč (4500 → „4 500 Kč“). */
function kc(?int $castka): string {
    return $castka === null ? '—' : number_format((float)$castka, 0, ',', ' ') . ' Kč';
}

/**
 * Obsah potvrzovacího e-mailu účastníkovi — VŽDY z ULOŽENÉ registrace,
 * ne z ceny platné v okamžiku odeslání e-mailu (bezpečné i pro opožděné odeslání).
 * Vrací ['predmet', 'nadpis', 'obsah'].
 */
function email_potvrzeni(array $uc, array $reg): array {
    $osob = (int)($reg['pocet_osob'] ?? 1);
    $osob_text = $osob === 1 ? '1 osoba' : ($osob <= 4 ? "$osob osoby" : "$osob osob");
    $cena_os = isset($reg['cena_za_osobu']) && $reg['cena_za_osobu'] !== null ? (int)$reg['cena_za_osobu'] : null;
    $celkem  = isset($reg['cena_celkem']) && $reg['cena_celkem'] !== null ? (int)$reg['cena_celkem'] : null;
    $ubytovani = (int)($reg['ubytovani'] ?? 0) === 1;

    $obsah = '<p style="margin:0 0 16px;">Dobr&#253; den,</p>'
        . '<p style="margin:0 0 16px;">d&#283;kujeme za Va&#353;i registraci na <strong>' . e(NAZEV_AKCE) . '</strong> — multioborov&#233; setk&#225;n&#237; pro ambulantn&#237; specialisty.</p>'
        . mail_box(
            '<strong style="text-transform:uppercase;letter-spacing:.5px;">Term&#237;n:</strong> ' . e(TERMIN_AKCE) . '<br>'
          . '<strong style="text-transform:uppercase;letter-spacing:.5px;">M&#237;sto:</strong> ' . e(MISTO_AKCE) . '<br>'
          . '<strong style="text-transform:uppercase;letter-spacing:.5px;">Po&#269;et osob:</strong> ' . e($osob_text) . '<br>'
          . '<strong style="text-transform:uppercase;letter-spacing:.5px;">Cena za osobu:</strong> ' . e(kc($cena_os)) . ($reg['poplatek'] ? ' (' . e((string)$reg['poplatek']) . ' registrace)' : '') . '<br>'
          . '<strong style="text-transform:uppercase;letter-spacing:.5px;">Celkem:</strong> ' . e(kc($celkem)) . '<br>'
          . '<strong style="text-transform:uppercase;letter-spacing:.5px;">Z&#225;jem o ubytov&#225;n&#237;:</strong> ' . ($ubytovani ? 'ano' : 'ne')
          . ($ubytovani ? ' — ozve se V&#225;m Josef Pokorn&#253; (' . e(MAIL_UBYTOVANI) . '). Tato volba nen&#237; rezervac&#237; pokoje.' : ''))
        . '<p style="margin:0 0 16px;">Ohledn&#283; platby za registraci V&#225;s budeme kontaktovat e-mailem.</p>'
        . '<p style="margin:0 0 16px;">V&nbsp;p&#345;&#237;pad&#283; dotaz&#367; se obra&#357;te na <a href="mailto:' . e(MAIL_ORGANIZATOR) . '" style="color:#0027BA;">' . e(MAIL_ORGANIZATOR) . '</a> nebo +420&nbsp;604&nbsp;289&nbsp;352.</p>'
        . '<p style="margin:0;">T&#283;&#353;&#237;me se na V&#225;s!<br><strong>T&#253;m ' . e(NAZEV_AKCE) . '</strong></p>';

    return ['predmet' => 'Potvrzení registrace — ' . NAZEV_AKCE,
            'nadpis'  => 'D&#283;kujeme za va&#353;i registraci',
            'obsah'   => $obsah];
}
