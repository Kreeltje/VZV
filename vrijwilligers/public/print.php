<?php
// Printversie (of PDF via "Opslaan als PDF") van één taak of van alle taken: wie er is ingepland en de subtaken (stappen).
// print.php?id=12  -> één taak
// print.php?alle=1 -> alle taken, elke taak op een nieuwe pagina
// &tel=1           -> telefoonnummers erbij (standaard niet, zodat een lijst aan de muur geen nummers toont)

require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

$id = (int) ($_GET['id'] ?? 0);
$alle = !empty($_GET['alle']);
$metTelefoon = !empty($_GET['tel']);

if (!$alle && !$id) {
    header('Location: tasks.php');
    exit;
}

// ---------- Gegevens ophalen (een paar vaste queries, ook bij alle taken) ----------

if ($alle) {
    // Per hoofdtaak (in de volgorde van het overzicht), taken zonder hoofdtaak achteraan
    $tasks = $pdo->query("SELECT t.*, m.name AS main_task_name FROM tasks t LEFT JOIN main_tasks m ON m.id = t.main_task_id ORDER BY m.id IS NULL, m.sort_order, m.name, t.name")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->prepare("SELECT t.*, m.name AS main_task_name FROM tasks t LEFT JOIN main_tasks m ON m.id = t.main_task_id WHERE t.id = ?");
    $stmt->execute([$id]);
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$tasks) {
        http_response_code(404);
        exit('Taak niet gevonden');
    }
}

$taskIds = array_map(fn($t) => (int) $t['id'], $tasks);

function haalOp(PDO $pdo, string $sql, array $ids): array
{
    if (!$ids) return [];
    $plekken = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(str_replace('(?)', "($plekken)", $sql));
    $stmt->execute(array_values($ids));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$subtasks = haalOp($pdo, "SELECT * FROM subtasks WHERE task_id IN (?) ORDER BY sort_order, name", $taskIds);
$subtaskIds = array_map(fn($s) => (int) $s['id'], $subtasks);

$subPerTaak = [];
foreach ($subtasks as $s) $subPerTaak[(int) $s['task_id']][] = $s;

// Ingeplande vrijwilligers per taak (bij subtaken plan je niemand in)
$mensenPerTaak = [];
foreach (haalOp($pdo, "SELECT ta.task_id AS koppel_id, v.* FROM task_assignments ta INNER JOIN volunteers v ON v.id = ta.volunteer_id WHERE ta.task_id IN (?)", $taskIds) as $v) {
    $mensenPerTaak[(int) $v['koppel_id']][] = $v;
}

// Bijlagen (alleen de namen, om te laten zien dat er iets bij hoort)
$bijlagenPerTaak = [];
$bijlagenPerSub = [];
foreach (haalOp($pdo, "SELECT task_id, subtask_id, filename FROM attachments WHERE task_id IN (?) ORDER BY filename", $taskIds) as $b) {
    $bijlagenPerTaak[(int) $b['task_id']][] = $b['filename'];
}
foreach (haalOp($pdo, "SELECT task_id, subtask_id, filename FROM attachments WHERE subtask_id IN (?) ORDER BY filename", $subtaskIds) as $b) {
    $bijlagenPerSub[(int) $b['subtask_id']][] = $b['filename'];
}

// Op achternaam sorteren, net als in de rest van de app
function sorteerMensen(array $mensen): array
{
    usort($mensen, function ($a, $b) {
        $sleutel = fn($v) => mb_strtolower(trim(($v['last_name'] ?? '') ?: ($v['first_name'] ?? '') ?: vrijwilligerNaam($v)) . ' ' . ($v['first_name'] ?? ''));
        return strcmp($sleutel($a), $sleutel($b));
    });
    return $mensen;
}

function datumNl(?string $datum): string
{
    if (!$datum || !strtotime($datum)) return '';
    $dagen = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'];
    $maanden = ['', 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
    $t = strtotime($datum);
    return $dagen[(int) date('w', $t)] . ' ' . date('j', $t) . ' ' . $maanden[(int) date('n', $t)] . ' ' . date('Y', $t);
}

function status(int $ingepland, int $nodig): array
{
    if ($nodig > 0 && $ingepland >= $nodig) return ['s-vol', 'Volledig bezet'];
    if ($ingepland > 0) return ['s-deels', $nodig > 0 ? 'Nog ' . ($nodig - $ingepland) . ' nodig' : 'Ingepland'];
    return ['s-leeg', 'Niemand ingepland'];
}

// Lijst met namen, aangevuld met lege regels voor open plekken (handig om op papier in te vullen)
function mensenLijst(array $mensen, int $nodig, bool $metTelefoon): void
{
    $mensen = sorteerMensen($mensen);
    $regels = max(count($mensen), $nodig);
    if ($regels === 0) {
        echo '<p class="leeg">Nog niemand ingepland.</p>';
        return;
    }
    echo '<ul class="mensen">';
    for ($i = 0; $i < $regels; $i++) {
        if (isset($mensen[$i])) {
            $v = $mensen[$i];
            echo '<li><span class="naam">' . e(vrijwilligerNaam($v)) . '</span>';
            if ($metTelefoon && !empty($v['phone'])) echo '<span class="tel">' . e($v['phone']) . '</span>';
            echo '</li>';
        } else {
            echo '<li class="open"><span class="naam">Open plek</span><span class="lijn"></span></li>';
        }
    }
    echo '</ul>';
}

function bijlagenRegel(array $namen): void
{
    if (!$namen) return;
    echo '<p class="bijlagen"><i class="bi bi-paperclip"></i> Bijlagen: ' . e(implode(', ', $namen)) . '</p>';
}

$paginaTitel = $alle ? 'Alle taken' : $tasks[0]['name'];
$parameters = fn(bool $tel) => '?' . http_build_query(array_filter(['id' => $alle ? null : $id, 'alle' => $alle ? 1 : null, 'tel' => $tel ? 1 : null]));
$terug = $alle ? 'tasks.php' : 'task.php?id=' . $id;
$vandaag = datumNl(date('Y-m-d'));
?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($paginaTitel) ?> · Planning VZV</title>
<link rel="icon" href="favicon.ico">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@1,800&family=Barlow:wght@400;600;700&display=swap" rel="stylesheet">
<link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/css/print.css?v=2" rel="stylesheet">
</head>
<body>

<div class="balk">
    <a class="knop licht" href="<?= e($terug) ?>"><i class="bi bi-arrow-left"></i> Terug</a>
    <span class="balk-titel"><?= $alle ? count($tasks) . ' taken' : 'Printversie' ?></span>
    <a class="knop licht" href="<?= e($parameters(!$metTelefoon)) ?>">
        <i class="bi <?= $metTelefoon ? 'bi-telephone-x' : 'bi-telephone' ?>"></i>
        <?= $metTelefoon ? 'Zonder telefoonnummers' : 'Met telefoonnummers' ?>
    </a>
    <button class="knop" type="button" onclick="window.print()"><i class="bi bi-printer"></i> Printen of PDF</button>
</div>
<p class="tip">Tip: kies bij het printen <strong>"Opslaan als PDF"</strong> als printer om er een PDF van te maken.</p>

<?php if (!$tasks): ?>
    <p class="vel leeg">Er zijn nog geen taken.</p>
<?php endif; ?>

<?php foreach ($tasks as $task):
    $tid = (int) $task['id'];
    $subs = $subPerTaak[$tid] ?? [];
    $mensen = $mensenPerTaak[$tid] ?? [];
    $nodig = (int) ($task['required_volunteers'] ?? 0);
    [$klasse, $tekst] = status(count($mensen), $nodig);
?>
<section class="vel">

    <header class="kop">
        <img src="assets/img/logo.png" alt="VZV">
        <div>
            <div class="kop-label">Vrijwilligersplanning<?= !empty($task['main_task_name']) ? ' · ' . e($task['main_task_name']) : '' ?></div>
            <h1><?= e($task['name']) ?></h1>
        </div>
    </header>

    <ul class="meta">
        <?php if (!empty($task['start_date'])): ?><li><i class="bi bi-calendar-event"></i> <?= e(datumNl($task['start_date'])) ?></li><?php endif; ?>
        <?php if (!empty($task['frequency'])): ?><li><i class="bi bi-arrow-repeat"></i> <?= e(frequencyLabel($task['frequency'])) ?></li><?php endif; ?>
        <?php if (!empty($task['location'])): ?><li><i class="bi bi-geo-alt"></i> <?= e($task['location']) ?></li><?php endif; ?>
        <?php if ($nodig): ?><li><i class="bi bi-people"></i> <?= min(count($mensen), $nodig) ?> van <?= $nodig ?> plekken bezet</li><?php endif; ?>
    </ul>

    <?php if (!empty($task['description'])): ?>
        <p class="omschrijving"><?= nl2br(e($task['description'])) ?></p>
    <?php endif; ?>

    <article class="blok">
        <div class="blok-kop">
            <h2>Ingepland</h2>
            <span class="teller"><?= count($mensen) ?><?= $nodig ? ' / ' . $nodig : '' ?></span>
            <span class="status <?= $klasse ?>"><?= e($tekst) ?></span>
        </div>
        <?php mensenLijst($mensen, $nodig, $metTelefoon); ?>
    </article>

    <?php if ($subs): ?>
        <article class="blok">
            <div class="blok-kop"><h2>Subtaken</h2></div>
            <ol class="stappen">
            <?php foreach ($subs as $s): $sid = (int) $s['id']; ?>
                <li>
                    <span class="stap-naam"><?= e($s['name']) ?></span>
                    <?php if (!empty($s['notes'])): ?><div class="notitie"><?= nl2br(e($s['notes'])) ?></div><?php endif; ?>
                    <?php bijlagenRegel($bijlagenPerSub[$sid] ?? []); ?>
                </li>
            <?php endforeach; ?>
            </ol>
        </article>
    <?php endif; ?>

    <?php if (!empty($task['notes'])): ?>
        <div class="notitie groot"><strong>Opmerkingen</strong><br><?= nl2br(e($task['notes'])) ?></div>
    <?php endif; ?>

    <?php bijlagenRegel($bijlagenPerTaak[$tid] ?? []); ?>

    <footer class="voet">VV VZV · Vrijwilligersplanning · afgedrukt op <?= e($vandaag) ?></footer>

</section>
<?php endforeach; ?>

</body>
</html>
