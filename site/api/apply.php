<?php
/* POST: a maker applies to sell here. {shop, name, phone, email, city, state, about, site}. Nobody gets a login until the team approves them. */
require __DIR__ . '/../../app/bootstrap.php';
$in = api_in();
if (setting('sellers_open') !== '1') json_out(['error' => 'Abhi naye seller nahi le rahe.'], 409);
if (too_many('apply', 5, 60)) json_out(['error' => 'Bahut baar ho gaya. Ek ghante baad try kar.'], 429);
$t = fn(string $k, int $max) => clip(is_string($in[$k] ?? null) ? $in[$k] : '', $max);
if ($t('site', 100) !== '') json_out(['done' => true]);   // a box people can't see; only robots fill it
$a = ['shop' => $t('shop', 60), 'name' => $t('name', 80), 'phone' => mobile($t('phone', 20)), 'email' => strtolower($t('email', 120)), 'city' => $t('city', 60), 'state' => $t('state', 60), 'about' => mb_substr(trim(is_string($in['about'] ?? null) ? $in['about'] : ''), 0, 1500)];
$bad = [];
if (mb_strlen($a['shop']) < 2) $bad['shop'] = 'Dukaan ka naam likh.';
if (mb_strlen($a['name']) < 2) $bad['name'] = 'Apna naam likh.';
if ($a['phone'] === '') $bad['phone'] = '10 digit ka mobile number daal.';
if ($a['email'] !== '' && !filter_var($a['email'], FILTER_VALIDATE_EMAIL)) $bad['email'] = 'Yeh email sahi nahi lag raha.';
if (mb_strlen($a['city']) < 2) $bad['city'] = 'City likh.';
if (!in_array($a['state'], STATES, true)) $bad['state'] = 'State chun.';
if (mb_strlen($a['about']) < 20) $bad['about'] = 'Thoda aur bata. Kya banata hai, kitne saal se?';
if ($bad) json_out(['error' => 'Kuch galat hai. Laal wale dekh.', 'fields' => $bad], 422);
note_attempt('apply');
if (qv("SELECT 1 FROM sellers WHERE phone = ? AND status = 'applied'", [$a['phone']])) json_out(['done' => true]);   // already waiting
q("INSERT INTO sellers (name, person, phone, email, city, state, about, commission, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'applied')", [$a['shop'], $a['name'], $a['phone'], $a['email'], $a['city'], $a['state'], $a['about'], (int) setting('default_commission')]);
send_mail(setting('notify_email'), "New seller application: {$a['shop']}", "{$a['name']}, {$a['phone']}, {$a['city']}\n\n{$a['about']}\n\nhttps://pagalhaikya.com/admin/sellers.php?show=applied\n");
json_out(['done' => true]);
