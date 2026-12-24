<?php
/* The customer's own copy of the invoice, opened from their order page with its secret link. */
require __DIR__ . '/../app/invoice.php';
$o = get('t') !== '' ? q1('SELECT * FROM orders WHERE token = ?', [get('t')]) : null;
if ($o) $o = invoiced_order($o);
if (!$o || $o['test'] || !in_array($o['status'], INVOICED, true) || $o['status'] === 'confirmed' || !was_paid($o)) redirect('order.html');
$inv = invoice($o); header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
?>
<!doctype html>
<html lang="en-IN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Bill <?= h($inv['number']) ?> | Pagal Hai Kya?</title><link rel="icon" href="img/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wdth,wght@75..125,100..800&display=swap"><link rel="stylesheet" href="css/admin.css"></head>
<body><main><div class="top noprint"><h1>Asli bill</h1><div class="row"><a class="btn" href="order.html?t=<?= h(get('t')) ?>">Order pe wapas</a><button class="btn red" onclick="print()">Print ya PDF</button></div></div>
<?php invoice_paper($o, $inv) ?></main></body></html>
