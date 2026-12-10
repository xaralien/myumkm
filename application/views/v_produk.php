<!-- application/views/v_produk.php -->
<?php
$harga_dasar = (int) $p['price'];
$url_gambar = base_url('upload/produk/' . $p['image']);
$link_toko = site_url('toko/' . $p['store_slug']);

// Pesan WhatsApp disiapkan lengkap supaya penjual langsung tahu
// produk mana yang ditanyakan, tanpa pembeli perlu menjelaskan ulang.
$pesan_wa = rawurlencode(
    'Halo ' . nama_toko($p['store_name'], $p['store_district']) . ', saya mau tanya produk "'
    . $p['name'] . '" - ' . current_url()
);

$label_jarak = array(
    1 => 'Toko di kecamatanmu',
    2 => 'Toko di kotamu',
    3 => 'Toko di provinsimu',
);
?>

<div class="untree_co-section before-footer-section produk-detail">
    <div class="container">

        <!-- Jejak navigasi: pembeli sering mendarat di sini dari tautan yang
         dibagikan, jadi perlu tahu sedang ada di mana. -->
        <nav class="remah" aria-label="Jejak navigasi">
            <a href="<?= site_url('shop') ?>">Katalog</a>
            <?php if (!empty($p['category_slug'])): ?>
                <span>/</span>
                <a href="<?= site_url('shop') . '?category=' . html_escape($p['category_slug']) ?>">
                    <?= html_escape($p['category_name']) ?>
                </a>
            <?php endif; ?>
            <span>/</span>
            <strong><?= html_escape($p['name']) ?></strong>
        </nav>

        <?php if ($jarak === 4): ?>
            <div class="alert-box alert-warn mb-4">
                Toko ini berada di <?= html_escape($p['store_province']) ?>, di luar provinsi
                yang kamu pilih. Toko ini mungkin tidak melayani pengiriman ke wilayahmu &mdash;
                ongkirnya akan terlihat saat checkout.
            </div>
        <?php endif; ?>

        <div class="row">

            <!-- ==================== FOTO ==================== -->
            <div class="col-lg-6 mb-4 mb-lg-0">
  <div class="produk-foto">
    <img id="fotoUtama" src="<?= $url_gambar ?>"
         data-asal="<?= $url_gambar ?>"
         alt="<?= html_escape($p['name']) ?>" class="img-fluid">
  </div>

  <?php
/* Kumpulkan semua gambar yang ada: produk, lalu varian, lalu tambahan.
   Duplikat dibuang - beberapa varian bisa memakai foto yang sama. */
$galeri = array(array('url' => $url_gambar, 'label' => 'Foto utama'));
$sudah = array($p['image']);

foreach ($variants as $v) {
    if (!empty($v['image']) && !in_array($v['image'], $sudah, TRUE)) {
        $sudah[] = $v['image'];
        $galeri[] = array(
            'url' => base_url('upload/produk/' . $v['image']),
            'label' => $v['name'],
        );
    }
}
foreach ($addons as $a) {
    if (!empty($a['image']) && !in_array($a['image'], $sudah, TRUE)) {
        $sudah[] = $a['image'];
        $galeri[] = array(
            'url' => base_url('upload/produk/' . $a['image']),
            'label' => $a['name'],
        );
    }
}
?>
 
  <?php if (count($galeri) > 1): ?>
    <!-- Deretan thumbnail. Tetap ditampilkan walau gambar juga berubah
         otomatis saat memilih varian - pembeli sering ingin kembali
         melihat foto utama tanpa mengubah pilihannya. -->
    <div class="produk-galeri" id="produkGaleri">
      <?php foreach ($galeri as $i => $g): ?>
        <button type="button" class="produk-thumb<?= $i === 0 ? ' is-aktif' : '' ?>"
                data-gambar="<?= html_escape($g['url']) ?>"
                aria-label="Lihat <?= html_escape($g['label']) ?>">
          <img src="<?= html_escape($g['url']) ?>" alt="" loading="lazy">
        </button>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

            <!-- ==================== INFORMASI ==================== -->
            <div class="col-lg-6">

                <?php if (!empty($p['category_name'])): ?>
                    <p class="produk-kategori"><?= html_escape($p['category_name']) ?></p>
                <?php endif; ?>

                <h1 class="produk-nama"><?= html_escape($p['name']) ?></h1>

                <!-- Harga ikut berubah saat varian dan tambahan dipilih.
             Nilainya hanya untuk ditampilkan - server menghitung ulang
             semuanya saat produk masuk keranjang. -->
                <p class="produk-harga">
                    <span id="hargaTampil"><?= rupiah($harga_dasar) ?></span>
                    <?php if (count($variants) > 1): ?>
                        <em id="hargaKet">harga ukuran terkecil</em>
                    <?php endif; ?>
                </p>

                <?php $this->load->view('parts/produk_info_tambahan'); ?>

                <!-- ---------- PILIHAN ---------- -->
                <div class="produk-form"
                    data-id="<?= (int) $p['id'] ?>"
                    data-harga="<?= $harga_dasar ?>">

                    <?php if ($variants): ?>
    <p class="produk-label">Ukuran</p>
    <div class="produk-opsi" role="radiogroup" aria-label="Ukuran">
        <?php foreach ($variants as $i => $v): ?>
            <label class="produk-opt">
                <input type="radio" name="variant_id" value="<?= (int) $v['id'] ?>"
                    data-delta="<?= (int) $v['price_delta'] ?>"
                    data-gambar="<?= !empty($v['image']) ? base_url('upload/produk/' . $v['image']) : '' ?>"
                    <?= $i === 0 ? 'checked' : '' ?>>
                <span>
                    <em><?= html_escape($v['name']) ?></em>
                    <b><?= rupiah($harga_dasar + (int) $v['price_delta']) ?></b>
                </span>
            </label>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

                    <?php if ($addons): ?>
    <p class="produk-label">Tambahan <span>(opsional)</span></p>
    <div class="produk-chips">
        <?php foreach ($addons as $a): ?>
            <label class="produk-chip">
                <input type="checkbox" name="addons[]" value="<?= (int) $a['id'] ?>"
                    data-delta="<?= (int) $a['price_delta'] ?>"
                    data-gambar="<?= !empty($a['image']) ? base_url('upload/produk/' . $a['image']) : '' ?>">
                <span>
                    <?= html_escape($a['name']) ?>
                    <em><?= (int) $a['price_delta'] ? '+' . rupiah($a['price_delta']) : 'gratis' ?></em>
                </span>
            </label>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

                    <!-- ---------- JUMLAH & TOTAL ---------- -->
                    <div class="produk-bawah">
                        <div>
                            <p class="produk-total-label">Total</p>
                            <p class="produk-total" id="totalTampil"><?= rupiah($harga_dasar) ?></p>
                        </div>
                        <div class="qty-box">
                            <button type="button" class="qty-btn" data-qty="-1" aria-label="Kurangi">&minus;</button>
                            <span class="qty-num" id="qtyTampil">1</span>
                            <button type="button" class="qty-btn" data-qty="1" aria-label="Tambah">+</button>
                        </div>
                    </div>

                    <div class="produk-aksi">
                        <button type="button" class="btn btn-black-hover-outline btn-luar-jangkauan" data-act="add"<?= ! empty($ekstra['luar_jangkauan']) ? ' disabled title="Toko ini tidak mengirim ke lokasimu"' : '' ?>>
                            <?= t('Tambah ke keranjang') ?>
                        </button>
                        <!-- Beli sekarang: lewat wadah terpisah, jadi isi
                             keranjang yang sudah dikumpulkan tidak terganggu. -->
                        <button type="button" class="btn btn-primary btn-luar-jangkauan" data-act="buy"<?= ! empty($ekstra['luar_jangkauan']) ? ' disabled title="Toko ini tidak mengirim ke lokasimu"' : '' ?>>
                            <?= t('Beli sekarang') ?>
                        </button>
                    </div>

                    <p class="produk-catatan" data-note></p>

                    <!-- Tombol WhatsApp, bukan chat di dalam aplikasi. Penjual UMKM
               memang hidup di WhatsApp dan akan membalas jauh lebih cepat
               di sana. -->
                    <!-- <a class="produk-wa" href="https://wa.me/<?= $wa_toko ?>?text=<?= $pesan_wa ?>"
                        target="_blank" rel="noopener">
                        Tanya penjual lewat WhatsApp
                    </a> -->
                </div>

                <!-- ---------- PENGIRIMAN ---------- -->
                <div class="produk-kirim">
                    <p class="produk-label"><?= t('Pengiriman') ?></p>
                    <p class="produk-kirim-ok">
                        Dikirim dari <?= html_escape($p['store_district']) ?>,
                        <?= html_escape($p['store_regency']) ?>
                    </p>
                    <p class="produk-kirim-slot">
                        Diproses dalam <strong><?= (int) $proses ?> hari kerja</strong> setelah pembayaran diterima.
                    </p>
                    <p class="hint">Ongkos kirim dihitung dari alamatmu saat checkout.</p>
                </div>

            </div>
        </div>

        <!-- ==================== PRODUK CUSTOM ==================== -->
        <?php $tanya_produk = ! empty($p['is_custom']) && ! empty($p['pertanyaan']) ? (array) json_decode($p['pertanyaan'], TRUE) : array(); ?>
        <?php if ($tanya_produk): ?>
            <div class="row mt-4">
                <div class="col-lg-8">
                    <div class="produk-custom-info">
                        <strong>Produk ini dibuat sesuai permintaanmu.</strong>
                        Saat checkout kamu akan diminta mengisi:
                        <ul>
                            <?php foreach ($tanya_produk as $tq): if ( ! is_string($tq)) { continue; } ?>
                                <li><?= html_escape($tq) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- ==================== DESKRIPSI ==================== -->
        <?php if (!empty($p['description'])): ?>
            <div class="row mt-5">
                <div class="col-lg-8">
                    <h2 class="produk-sub"><?= t('Deskripsi') ?></h2>
                    <!-- Sudah disaring html_aman() saat disimpan, dan disaring lagi di sini
                         sebagai lapis kedua: data lama yang masuk sebelum penyaring
                         dipasang pun ikut aman. -->
                    <div class="produk-desk"><?= html_aman($p['description']) ?></div>
                </div>
            </div>
        <?php endif; ?>

        <!-- ==================== ASAL PENJUAL ====================
             Dipindah ke bawah deskripsi: di atas, kartu ini memisahkan
             foto dari pilihan varian, sehingga pembeli tidak sadar foto
             ikut berganti saat memilih. -->
        <div class="row mt-4">
            <div class="col-lg-8">
                <!-- ---------- TOKO ---------- -->
                <?php
                  /* Disembunyikan sementara (permintaan pemilik): rating &
                     jumlah terjual toko, dan tombol Tanya. Ubah ke TRUE
                     untuk menampilkannya lagi. */
                  $tampil_nilai_toko = FALSE;
                  $tampil_tanya      = FALSE;
                ?>
                <div class="produk-toko">
                    <!-- Seluruh bagian kiri jadi satu tautan ke halaman toko:
                         nama toko yang terlihat seperti judul tapi tidak bisa
                         diklik membuat orang mengira tokonya tidak punya
                         halaman sendiri. -->
                    <a class="produk-toko-info" href="<?= html_escape($link_toko) ?>">
                        <?php if (! toko_anonim()): ?>
                        <span class="produk-toko-nama"><?= html_escape($p['store_name']) ?></span>
                        <?php endif; ?>
                        <?php if ($tampil_nilai_toko): ?>
                        <?php $this->load->view('parts/toko_nilai', array(
                            'rating'        => $p['store_rating'],
                            'jumlah_ulasan' => $p['store_rating_count'],
                            'terjual'       => $p['store_terjual'],
                        )); ?>
                        <?php endif; ?>
                        <span class="produk-toko-lokasi">
                            <?= html_escape($p['store_district']) ?>,
                            <?= html_escape($p['store_regency']) ?>
                            <?php if ($jarak && isset($label_jarak[$jarak])): ?>
                                <span class="badge-jarak"><?= $label_jarak[$jarak] ?></span>
                            <?php endif; ?>
                        </span>
                    </a>

                    <!-- Tombol Tanya berdiri sendiri - inilah satu-satunya
                         jalan yang membawa produk ini ke dalam percakapan. -->
                    <?php if ($tampil_tanya): ?>
                    <?= form_open('chat/toko/' . $p['store_slug'], array('class' => 'produk-toko-tanya')) ?>
                        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                        <button type="submit">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                            Tanya
                        </button>
                    <?= form_close() ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ==================== PRODUK LAIN ==================== -->
        <?php if ($lainnya): ?>
            <div class="mt-5">
                <h2 class="produk-sub">Produk lain dari <?= toko_anonim() ? 'penjual ini' : html_escape($p['store_name']) ?></h2>
                <div class="row mt-3">
                    <?php foreach ($lainnya as $l): ?>
                        <div class="col-6 col-md-3 mb-4">
                            <div class="product-item">
                                <a class="product-item-link"
                                    href="<?= site_url('produk/' . $p['store_slug'] . '/' . $l['slug']) ?>">
                                    <img src="<?= base_url('upload/produk/' . $l['image']) ?>"
                                        alt="<?= html_escape($l['name']) ?>"
                                        class="img-fluid product-thumbnail" loading="lazy">
                                    <h3 class="product-title"><?= html_escape($l['name']) ?></h3>
                                    <strong class="product-price">
                                        <?php if ((int) $l['variant_count'] > 1): ?>
                                            <span class="price-prefix">Mulai</span>
                                        <?php endif; ?>
                                        <?= rupiah($l['price']) ?>
                                    </strong>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

    </div>
</div>

<script>
    window.PRODUK_URLS = {
        add: '<?= site_url('cart/add') ?>',
        langsung: '<?= site_url('cart/beli_langsung') ?>',
        clear: '<?= site_url('cart/clear') ?>',
        checkout: '<?= site_url('checkout') ?>'
    };
    window.CSRF = {
        name: '<?= $this->security->get_csrf_token_name() ?>',
        hash: '<?= $this->security->get_csrf_hash() ?>'
    };
</script>
<script src="<?= aset('assets/js/produk.js') ?>"></script>
<script src="<?= aset('assets/js/produk-galeri.js') ?>"></script>

<!-- ============================ ULASAN ============================= -->
<section class="untree_co-section ul-bagian" id="ulasan">
  <div class="container">
    <div class="ul-bagian-kepala">
      <h2 class="ul-sub"><?= t('Ulasan') ?></h2>
      <a href="<?= site_url('ulasan/produk/' . $p['store_slug'] . '/' . $p['slug']) ?>" class="ul-semua">
        Lihat semua &rarr;
      </a>
    </div>

    <?php if ((int) $ulasan_ringkas['total'] === 0): ?>
      <p class="ul-kosong">
        Belum ada ulasan untuk produk ini. Jadilah yang pertama setelah pesananmu sampai.
      </p>
    <?php else: ?>

      <?php
        /* Alamat halaman ini dengan filter diganti. Filter bekerja langsung
           di sini - pembeli tidak perlu pindah halaman hanya untuk melihat
           ulasan berbintang 5 atau yang ada fotonya. */
        $dasar_u = site_url('produk/' . $p['store_slug'] . '/' . $p['slug']);

        $url_u = function (array $ganti = array()) use ($dasar_u, $ulasan_filter) {
          $q = array_filter(array(
            'ub'     => $ulasan_filter['rating'] ?: NULL,
            'umedia' => $ulasan_filter['media'] ? '1' : NULL,
          ));
          foreach ($ganti as $k => $v) {
            $k = ($k === 'bintang') ? 'ub' : (($k === 'media') ? 'umedia' : $k);
            if ($v === NULL) { unset($q[$k]); } else { $q[$k] = $v; }
          }
          // #ulasan: halaman kembali ke bagian ini setelah filter ditekan,
          // bukan melompat ke puncak halaman.
          return $dasar_u . ($q ? '?' . http_build_query($q) : '') . '#ulasan';
        };
      ?>

      <?php $this->load->view('parts/ulasan_ringkas', array(
          'ringkasan' => $ulasan_ringkas,
          'tautan_filter' => function ($b) use ($url_u) { return $url_u(array('bintang' => $b)); },
      )); ?>

      <div class="ul-isi-utama">
        <?php $this->load->view('parts/ulasan_filter', array(
            'ringkasan' => $ulasan_ringkas,
            'filter'    => $ulasan_filter,
            'url'       => $url_u,
        )); ?>

        <div class="ul-daftar-wrap">
          <?php if ($ulasan_media && ! $ulasan_filter['rating'] && ! $ulasan_filter['media']): ?>
            <!-- Galeri gabungan semua ulasan. Diberi pembatas di bawahnya
                 supaya jelas terpisah dari media milik tiap ulasan - tanpa
                 itu keduanya terbaca sebagai satu deretan panjang. -->
            <section class="ul-galeri">
              <h3 class="ul-sub-kecil">Foto &amp; video pembeli</h3>
              <?php $this->load->view('parts/ulasan_media', array('media' => $ulasan_media)); ?>
            </section>
          <?php endif; ?>

          <div class="ul-daftar-kepala">
            <h3 class="ul-sub-kecil">Ulasan pembeli</h3>
            <span class="hint">
              <?php if ($ulasan_filter['rating'] || $ulasan_filter['media']): ?>
                <?= (int) $ulasan_cocok ?> ulasan cocok dengan filter
              <?php else: ?>
                <?= count($ulasan_terbaru) ?> dari <?= (int) $ulasan_ringkas['total'] ?> ulasan
              <?php endif; ?>
            </span>
          </div>

          <?php $this->load->view('parts/ulasan_daftar', array('ulasan' => $ulasan_terbaru)); ?>

          <?php if ($ulasan_cocok > count($ulasan_terbaru)): ?>
            <p class="text-center mt-3">
              <a href="<?= site_url('ulasan/produk/' . $p['store_slug'] . '/' . $p['slug']) ?>"
                 class="btn btn-black-hover-outline">
                Lihat semua <?= (int) $ulasan_ringkas['total'] ?> ulasan
              </a>
            </p>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<script src="<?= aset('assets/js/media-penuh.js') ?>"></script>
