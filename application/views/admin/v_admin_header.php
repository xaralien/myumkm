<!-- application/views/admin/v_admin_header.php -->
<!doctype html>
<html lang="<?= preferensi('bahasa') === 'id' ? 'id' : preferensi('bahasa') ?>" class="<?= preferensi_kelas() ?>">

<head>
  <meta charset="utf-8">
  <!-- viewport-fit=cover: halaman digambar sampai tepi layar, lalu isinya
       dijauhkan dari poni & bilah bawah lewat env(safe-area-inset-*) di CSS. -->
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Panel &middot; <?= html_escape($me['name']) ?></title>
  <link href="<?= aset('assets/css/bootstrap.min.css') ?>" rel="stylesheet">
  <link href="<?= aset('assets/css/style.css') ?>" rel="stylesheet">
  <link href="<?= aset('assets/css/order.css') ?>" rel="stylesheet">
  <?php /* Mode hemat kuota: huruf web tidak diunduh, pakai huruf bawaan HP. */ ?>
  <?php if (preferensi('hemat') !== '1'): ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap">
  <?php endif; ?>
  <!-- Tema sesudah order.css, sama seperti halaman publik. -->
  <link rel="stylesheet" href="<?= aset('assets/css/tema-nusantara.css') ?>">
  <link rel="stylesheet" href="<?= aset('assets/css/fitur.css') ?>">
  <!-- PWA: bisa dipasang di layar utama HP & tetap terbuka saat sinyal hilang. -->
  <link rel="manifest" href="<?= site_url('manifest.webmanifest') ?>">
  <meta name="theme-color" content="#22466C">
  <link rel="apple-touch-icon" href="<?= aset('assets/images/pwa-192.png') ?>">
</head>

<body class="panel-body">

  <nav class="panel-nav">
    <div class="container">
      <a href="<?= site_url($me['role'] === 'admin' ? 'admin' : ($me['role'] === 'pendamping' ? 'pendamping' : 'seller')) ?>" class="panel-brand">
        <?= $me['role'] === 'admin' ? 'Admin' : ($me['role'] === 'pendamping' ? 'Pendamping' : 'Toko') ?>
      </a>

      <?php
        /* Menu dikelompokkan supaya tetap muat di layar - tiap kelompok
           <details> (bekerja tanpa JavaScript, bisa dibuka dengan keyboard). */
        $aktif = function ($awalan) {
          foreach ((array) $awalan as $a) { if (strpos(uri_string(), $a) === 0) return ' is-aktif'; }
          return '';
        };
        /* Tanda merah: jumlah hal yang menunggu tindakan admin (Antrian_model).
           Kunci $antrian = url menu; grup menampilkan totalnya. */
        $antrian = array();
        if ($me['role'] === 'admin') {
          $ci_antrian = get_instance();
          $ci_antrian->load->model('antrian_model');
          $antrian = $ci_antrian->antrian_model->admin();
        }
        $tanda = function ($n, $judul = '') {
          return $n > 0 ? ' <span class="panel-tanda" title="' . html_escape($judul) . '">' . ($n > 99 ? '99+' : (int) $n) . '</span>' : '';
        };
        $grup = function ($judul, array $isi, $awalan) use ($aktif, $antrian, $tanda) {
          /* Item boleh berupa url => label, atau url-asli => array(label, url-antrian)
             bila halamannya perlu disaring ke yang menunggu saja. */
          $total = 0; $baris = '';
          foreach ($isi as $url => $label) {
            $kunci = $url;
            if (is_array($label)) { list($label, $kunci) = $label; }
            $n = isset($antrian[$kunci]) ? $antrian[$kunci] : 0;
            // Ada yang menunggu -> tautan langsung ke daftar yang tersaring.
            if ($n > 0) { $url = $kunci; }
            $total += $n;
            $baris .= '<a href="' . site_url($url) . '">' . $label . $tanda($n, $n . ' menunggu') . '</a>';
          }
          echo '<details class="panel-grup' . $aktif($awalan) . '"><summary>' . $judul . $tanda($total, $total . ' hal menunggu tindakan') . '</summary><div class="panel-grup-isi">' . $baris . '</div></details>';
        };
      ?>
      <div class="panel-links">
        <?php if ($me['role'] === 'admin'): ?>
          <a href="<?= site_url('admin') ?>" class="<?= trim($aktif(array('admin/dashboard'))) ?>">Ringkasan</a>
          <?php $grup('Toko', array('admin/stores' => array('Daftar toko', 'admin/stores?status=menunggu'), 'admin/verifikasi' => 'Verifikasi legalitas',
                                    'admin/pendamping' => 'Pendamping', 'pendamping' => 'Panel pendamping', 'admin/peta' => 'Peta sebaran'),
                      array('admin/stores', 'admin/verifikasi', 'admin/pendamping', 'admin/peta')); ?>
          <?php $grup('Katalog', array('admin/categories' => 'Kategori',
                                       'admin/moderasi' => array('Moderasi produk', 'admin/moderasi?saring=dilaporkan'),
                                       'admin/moderasi/ulasan' => array('Moderasi ulasan', 'admin/moderasi/ulasan?saring=dilaporkan'), 'admin/banner' => 'Banner & promo'),
                      array('admin/categories', 'admin/moderasi', 'admin/banner')); ?>
          <?php $grup('Transaksi', array('admin/keuangan' => 'Keuangan & pencairan',
                                         'admin/keuangan/refund' => array('Pengembalian dana', 'admin/keuangan/refund?status=disetujui'),
                                         'admin/sengketa' => 'Pusat sengketa',
                                         'admin/voucher' => 'Voucher platform'),
                      array('admin/keuangan', 'admin/sengketa', 'admin/voucher')); ?>
          <a href="<?= site_url('admin/analitik') ?>" class="<?= trim($aktif('admin/analitik')) ?>">Analitik</a>
          <a href="<?= site_url('admin/akademi') ?>" class="<?= trim($aktif('admin/akademi')) ?>">Akademi</a>
          <?php $grup('Lainnya', array('admin/users' => 'Akun', 'admin/broadcast' => 'Broadcast', 'admin/pengaturan' => 'Pengaturan',
                                       'admin/pengaturan/notifikasi' => 'Notifikasi keluar', 'admin/pengaturan/audit' => 'Log audit'),
                      array('admin/users', 'admin/broadcast', 'admin/pengaturan')); ?>
        <?php elseif ($me['role'] === 'pendamping'): ?>
          <a href="<?= site_url('pendamping') ?>">Toko binaan</a>
        <?php elseif (isset($store['is_active']) && ! (int) $store['is_active']): ?>
          <!-- Toko belum disetujui: hanya profil & legalitas yang terbuka
               (lihat Seller_Controller::boleh_saat_menunggu). -->
          <a href="<?= site_url('seller/profile') ?>" class="<?= trim($aktif('seller/profile')) ?>">Profil toko</a>
          <a href="<?= site_url('seller/legalitas') ?>" class="<?= trim($aktif('seller/legalitas')) ?>">Legalitas</a>
        <?php else: ?>
          <a href="<?= site_url('seller') ?>" class="<?= uri_string() === 'seller' || strpos(uri_string(), 'seller/form') === 0 ? 'is-aktif' : '' ?>">Produk</a>
          <a href="<?= site_url('seller/orders') ?>" class="panel-link-notif<?= $aktif(array('seller/orders', 'seller/cetak')) ?>">
            Pesanan
            <!-- Lencana diisi panel-notif.js, berjalan di semua halaman
                 panel. Disembunyikan sampai ada isinya supaya tidak ada
                 titik kosong di menu. -->
            <span class="panel-lencana" data-notif="pesanan" hidden>0</span>
          </a>
          <a href="<?= site_url('seller/pesan') ?>" class="panel-link-notif<?= $aktif('seller/pesan') ?>">
            Pesan
            <span class="panel-lencana" data-notif="pesan" hidden>0</span>
          </a>
          <?php $grup('Keuangan', array('seller/pendapatan' => 'Pendapatan & pencairan', 'seller/pembukuan' => 'Pembukuan',
                                        'seller/laporan' => 'Laporan penjualan', 'seller/refund' => 'Refund', 'seller/sengketa' => 'Sengketa'),
                      array('seller/pendapatan', 'seller/pembukuan', 'seller/laporan', 'seller/refund', 'seller/sengketa')); ?>
          <?php $grup('Promosi', array('seller/voucher' => 'Voucher toko', 'seller/qr' => 'QR code toko', 'seller/template' => 'Balasan cepat chat'),
                      array('seller/voucher', 'seller/qr', 'seller/template')); ?>
          <?php $grup('Naik Kelas', array('seller/mulai' => 'Langkah awal', 'seller/naik_kelas' => 'Skor naik kelas',
                                          'seller/legalitas' => 'Legalitas', 'seller/akademi' => 'Akademi UMKM'),
                      array('seller/mulai', 'seller/naik_kelas', 'seller/legalitas', 'seller/akademi')); ?>
          <?php $grup('Toko', array('seller/profile' => 'Profil toko', 'seller/libur' => 'Mode libur', 'seller/ulasan' => 'Ulasan',
                                    'seller/massal' => 'Unggah massal', 'seller/ongkir' => 'Cek tarif kurir', 'toko/' . (isset($store['slug']) ? $store['slug'] : '') => 'Lihat tokoku'),
                      array('seller/profile', 'seller/libur', 'seller/ulasan', 'seller/massal', 'seller/ongkir')); ?>
        <?php endif; ?>
        <a href="<?= site_url('shop') ?>">Katalog</a>
        <a href="<?= site_url('auth/logout') ?>" class="panel-keluar">Keluar</a>
      </div>
    </div>
  </nav>

  <div class="container panel-isi">
    <?php if (isset($store['is_active']) && ! (int) $store['is_active'] && $me['role'] !== 'admin'):
      $ci_toko = get_instance();
      $ci_toko->load->model('toko_model');
      $st_toko = $ci_toko->toko_model->status($store);
      $alasan_toko = trim((string) (isset($store['status_alasan']) ? $store['status_alasan'] : ''));
    ?>
      <?php if ($st_toko === 'ditolak'): ?>
        <div class="alert-box alert-error mb-4 status-toko-banner" role="status">
          <strong>Pengajuan tokomu ditolak admin.</strong>
          <?php if ($alasan_toko !== ''): ?>Alasan: <?= html_escape($alasan_toko) ?>.<?php endif; ?>
          Perbaiki <a href="<?= site_url('seller/profile') ?>">profil toko</a> atau
          <a href="<?= site_url('seller/legalitas') ?>">dokumen legalitas</a>, lalu ajukan ulang.
          <?= form_open('seller/ajukan_ulang') ?>
            <button type="submit" class="btn btn-primary btn-sm">Ajukan ulang</button>
          <?= form_close() ?>
        </div>
      <?php elseif ($st_toko === 'nonaktif'): ?>
        <div class="alert-box alert-error mb-4" role="status">
          <strong>Tokomu dinonaktifkan admin.</strong>
          <?php if ($alasan_toko !== ''): ?>Alasan: <?= html_escape($alasan_toko) ?>.<?php endif; ?>
          Produkmu tidak tampil di katalog. Hubungi admin untuk mengaktifkannya kembali.
        </div>
      <?php else: ?>
        <div class="alert-box alert-warn mb-4" role="status">
          <strong>Tokomu menunggu persetujuan admin.</strong> Biasanya 1x24 jam. Sementara itu, lengkapi
          <a href="<?= site_url('seller/profile') ?>">profil toko</a> dan
          <a href="<?= site_url('seller/legalitas') ?>">dokumen legalitas</a> supaya pemeriksaannya cepat.
          Produk, pesanan, dan fitur toko lainnya terbuka setelah disetujui.
        </div>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($this->session->flashdata('sukses')): ?>
      <div class="alert-box alert-ok mb-4"><?= html_escape($this->session->flashdata('sukses')) ?></div>
    <?php endif; ?>
    <?php
      /* Pengumuman admin yang belum dibaca penjual - tampil di semua halaman panel. */
      if ($me['role'] !== 'admin' && ! empty($store['id']) && $this->db->table_exists('broadcast_toko')):
        $umum = $this->db->select('b.id, b.judul, b.isi, b.created_at', FALSE)->from('broadcast_toko t')
          ->join('broadcast b', 'b.id = t.broadcast_id')->where('t.store_id', (int) $store['id'])
          ->where('t.dibaca_at IS NULL', NULL, FALSE)->order_by('b.id', 'DESC')->limit(2)->get()->result_array();
        foreach ($umum as $u): ?>
          <div class="pengumuman mb-3">
            <div><strong>📢 <?= html_escape($u['judul']) ?></strong><p class="mb-0"><?= nl2br(html_escape($u['isi'])) ?></p></div>
            <?= form_open('seller/pengumuman/baca/' . (int) $u['id']) ?>
              <input type="hidden" name="balik" value="<?= html_escape(uri_string()) ?>">
              <button class="btn btn-sm btn-black-hover-outline">Sudah dibaca</button>
            <?= form_close() ?>
          </div>
    <?php endforeach; endif; ?>
    <?php if ($this->session->flashdata('info')): ?>
      <div class="alert-box alert-warn mb-4"><?= html_escape($this->session->flashdata('info')) ?></div>
    <?php endif; ?>
    <?php if ($this->session->flashdata('error')): ?>
      <div class="alert-box alert-error mb-4"><?= html_escape($this->session->flashdata('error')) ?></div>
    <?php endif; ?>