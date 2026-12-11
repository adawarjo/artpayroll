YªçŠx-®éÜj×¢ëiºÚ+Š§j[h‘éÜ¢éíçMS¢Ö¥¢ëiºÙbë5// Service worker Gaji ART.
// Halaman PHP & api.php selalu diambil langsung dari server (data gaji harus terbaru, tidak pernah di-cache).
// Aset statis (CSS/JS/ikon/font) di-cache supaya cepat; bila server tidak terjangkau tampil offline.html.
// Naikkan versi CACHE setiap kali file di assets/ diubah.
const CACHE = 'gaji-art-v5';
const PRECACHE = ['offline.html', 'assets/icons/icon-192.png'];

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
  e.waitUntil(caches.keys()
    .then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k))))
    .then(() => self.clients.claim()));
});

self.adÖÚ$z{-®éÜj×WfVçDÆ—7FVæW"‚vfWF6‚rÂRÓâ°¢6öç7B&WÒRç&WVW7C°¢–b‡&WæÖWF†öBÓÒttUBr’&WGW&ã°¢6öç7BW&ÂÒæWrU$Â‡&WçW&Â“° ¢–b‡&WæÖöFRÓÓÒvæf–vFRr’°¢Rç&W7öæEv—F‚†fWF6‚‡&W’æ6F6‚‚‚’Óâ66†W2æÖF6‚‚vöffÆ–æRæ‡FÖÂr’’“°¢&WGW&ã°¢Ð ¢6öç7B7FF—2Ò‡W&Âæ÷&–v–âÓÓÒÆö6F–öâæ÷&–v–âbbW&ÂçF†æÖRæ–æ6ÇVFW2‚rö76WG2òr’’ÇÂW&Âæ†÷7FæÖRÓÓÒv6Fâæ§6FVÆ—g"ææWBs°¢–b‚7FF—2’&WGW&ã°¢òò7FÆR×v†–ÆR×&WfÆ–FFS¢¶’66†RGVÇRÂW&&'V’F’&VÆ¶æp¢Rç&W7öæEv—F‚†66†W2æ÷Vâ„44„R’çF†Vâ†7–æ22Óâ°¢6öç7B66†VBÒv—B2æÖF6‚‡&W“°¢6öç7BæWBÒfWF6‚‡&W’çF†Vâ‡&W2Óâ°¢–b‡&W2æö²ÇÂ&W2çG—RÓÓÒv÷VRr’2çWB‡&WÂ&W2æ6ÆöæR‚’“°¢&WGW&â&W3°¢Ò’æ6F6‚‚‚’Óâ66†VB“°¢&WGW&â66†VBÇÂæWC°¢Ò’“°§Ò“°