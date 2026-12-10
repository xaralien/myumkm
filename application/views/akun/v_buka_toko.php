<!-- application/views/akun/v_buka_toko.php -->
<div class="hero hero-page">
  <div class="container"><div class="row"><div class="col-lg-12">
    <div class="intro-excerpt text-center"><h1>Buka toko</h1></div>
  </div></div></div>
</div>

<div class="untree_co-section before-footer-section">
  <div class="container"><div class="row justify-content-center"><div class="col-lg-7">

    <?php if ($this->session->flashdata('error')): ?>
      <div class="alert-box alert-error mb-4" role="alert"><?= html_escape($this->session->flashdata('error')) ?></div>
    <?php endif; ?>

    <?= form_open_multipart('akun/buka_toko') ?>

    <div class="form-card">
      <h3 class="form-card-title">Tentang tokomu</h3>
      <p class="hint mb-4">
        Toko baru ditinjau admin dulu sebelum tampil di katalog. Sambil menunggu,
        kamu sudah bisa masuk panel toko dan menambahkan produk.
      </p>

      <!-- Avatar ditaruh paling atas: ini hal pertama yang dilihat pembeli
           di kartu toko, dan penjual yang mengisinya sekarang tidak perlu
           kembali ke pengaturan nanti. Tetap OPSIONAL - memaksa unggah foto
           di langkah pertama adalah alasan umum orang berhenti mendaftar. -->
      <div class="profil-avatar mb-3">
        <img src="<?= base_url('assets/images/avatar.png') ?>" alt="" class="img-avatar" id="avatarPreview">
        <div>
          <label class="form-label" for="avatar">Avatar toko <span class="hint">(opsional)</span></label>
          <input type="file" id="avatar" name="avatar" class="form-control"
                 accept="image/jpeg,image/png,image/webp">
          <p class="hint">
            Logo atau foto produkmu. JPG, PNG, atau WEBP, maksimal 1 MB.
            Bisa diisi nanti lewat Profil Toko.
          </p>
          <p class="img-info" id="avatarInfo"></p>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label" for="store_name">Nama toko</label>
        <input type="text" id="store_name" name="store_name" class="form-control"
               value="<?= set_value('store_name') ?>" maxlength="120" required autofocus>
        <p class="hint">Harus berbeda dari toko lain. Nama ini tampil di setiap produkmu.</p>
        <?= form_error('store_name') ?>
      </div>

      <div class="mb-3">
        <label class="form-label" for="phone">WhatsApp toko</label>
        <input type="tel" id="phone" name="phone" class="form-control" placeholder="081234567890"
               value="<?= set_value('phone', $akun['phone']) ?>" required>
        <p class="hint">Pembeli menghubungimu lewat nomor ini.</p>
        <?= form_error('phone') ?>
      </div>

      <div class="mb-1">
        <label class="form-label" for="description">Deskripsi singkat <span class="hint">(opsional)</span></label>
        <textarea id="description" name="description" class="form-control" rows="3"
                  maxlength="1000"><?= set_value('description') ?></textarea>
      </div>
    </div>

    <div class="form-card">
      <h3 class="form-card-title">Lokasi toko</h3>
      <p class="hint mb-3">Menentukan pembeli mana yang melihat tokomu lebih dulu, dan tarif ongkirnya.</p>

      <div class="mb-3">
        <label class="form-label" for="address">Alamat toko</label>
        <textarea id="address" name="address" class="form-control" rows="2" required><?= set_value('address', $akun['address']) ?></textarea>
        <?= form_error('address') ?>
      </div>

      <span class="form-label">Wilayah</span>
      <div class="row">
        <div class="col-sm-4 mb-2">
          <select id="prov" class="form-control" aria-label="Provinsi" required>
            <option value="">Provinsi</option>
            <?php foreach ($provinces as $pr): ?>
              <option value="<?= (int) $pr['id'] ?>" <?= (int) $akun['province_id'] === (int) $pr['id'] ? 'selected' : '' ?>>
                <?= html_escape($pr['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-4 mb-2">
          <select id="reg" class="form-control" aria-label="Kabupaten atau kota" required disabled>
            <option value="">Kabupaten / Kota</option>
          </select>
        </div>
        <div class="col-sm-4 mb-2">
          <select id="dis" name="district_id" class="form-control" aria-label="Kecamatan" required disabled>
            <option value="">Kecamatan</option>
          </select>
        </div>
      </div>
      <?= form_error('district_id') ?>

      <?php
        // Titik awal: kiriman sebelumnya (kalau form gagal validasi), lalu
        // titik di profil akun - kebanyakan UMKM berjualan dari rumah.
        $lat_awal = set_value('latitude', isset($akun['latitude']) ? (string) $akun['latitude'] : '');
        $lng_awal = set_value('longitude', isset($akun['longitude']) ? (string) $akun['longitude'] : '');
      ?>
      <input type="hidden" name="latitude" id="inputLat" value="<?= html_escape($lat_awal) ?>">
      <input type="hidden" name="longitude" id="inputLng" value="<?= html_escape($lng_awal) ?>">

      <div class="peta-blok">
        <p class="hint mb-2">
          Tandai titik tokomu di peta &mdash; dipakai untuk urutan "Terdekat" di
          katalog. Klik peta atau geser penandanya; alamat dan wilayah di atas
          ikut terisi.
        </p>
        <div id="petaAlamat" class="peta-toko"></div>
        <div class="peta-aksi">
          <button type="button" class="btn btn-black-hover-outline btn-sm" id="btnLokasiSaya">
            Gunakan lokasi saya
          </button>
          <button type="button" class="btn btn-black-hover-outline btn-sm" id="btnCariAlamat">
            Cari dari alamat di atas
          </button>
        </div>
        <p class="peta-info" id="petaInfo" aria-live="polite"></p>
      </div>
    </div>

    <label class="akun-setuju">
      <input type="checkbox" name="setuju" value="1" required <?= set_checkbox('setuju', '1') ?>>
      <span>Produk yang saya jual adalah buatan atau usaha saya sendiri, dan saya
        bertanggung jawab atas pesanan yang masuk.</span>
    </label>
    <?= form_error('setuju') ?>

    <button type="submit" class="btn btn-primary mt-3">Buka toko</button>
    <?= form_close() ?>

  </div></div></div>
</div>

<script>
  window.REGION_URLS = {
    regencies: '<?= site_url('region/regencies') ?>',
    districts: '<?= site_url('region/districts') ?>'
  };
  // Wilayah akun dipakai sebagai titik awal - kebanyakan UMKM berjualan
  // dari rumah pemiliknya sendiri.
  window.PILIHAN_AWAL = {
    province: <?= (int) $akun['province_id'] ?>,
    regency:  <?= (int) $akun['regency_id'] ?>,
    district: <?= (int) $akun['district_id'] ?>
  };
</script>
<script src="<?= aset('assets/js/region-select.js') ?>"></script>
<script src="<?= aset('assets/js/avatar-preview.js') ?>"></script>

<!-- Leaflet dimuat hanya di halaman yang butuh peta. -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
  window.PETA_ALAMAT = {
    peta: 'petaAlamat',
    alamat: 'address',
    info: 'petaInfo',
    cari: 'btnCariAlamat',
    lokasiSaya: 'btnLokasiSaya',
    lat: 'inputLat',
    lng: 'inputLng',
    urlCocok: '<?= site_url('region/cocok') ?>'
  };
</script>
<script src="<?= aset('assets/js/peta-alamat.js') ?>"></script>
