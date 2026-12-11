Yªηx-®ιάjΧΆλiΊΪ+§j[h‘ιάΆινΫ]ΣΆΦ¥ΆλiΊΩbλ5<?php
/** Unduh backup semua data sebagai JSON. Pemulihan lewat api.php (aksi backup_pulihkan). */
require 'config.php';
require_login();

$out = ['app' => 'gaji-art', 'versi' => 1, 'dibuat' => date('c'), 'oleh' => $_SESSION['user']['nama'], 'tabel' => []];
foreach (BACKUP_TABEL as $t) if (tabel_adaΧ{h‘ιμ¶»§q«^v”ΡSPΥ
”“ΣH	KO™™]Ϊ[

NΒ‚XY\	ΠΫΫ[U\N\XΨ][Ϋ‹ΪΫΫΘΪ\Ω]]]‹N	ΚNΒXY\	ΠΫΫ[Q\άάΪ][Ϋ]XΪY[Θ[[[YOHXΪέ\YΨZKX\IΘ]J	ΦK[KYR\ΙΚH	ΛΫΫ‰ΚNΒXY\	ΠΨXΪKPΫΫ›Ϋ›Λ\έά™IΚNΒ™XΪΘΫΫ—Ω[ΫΩJ	έ]”ΣΣ—Τ‘UWΤ’S•”ΣΣ—ΥS‘TΠΠTQΥS’PΣΡJNΒ