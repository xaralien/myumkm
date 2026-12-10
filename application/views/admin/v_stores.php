<!-- application/views/admin/v_stores.php -->
<div class="panel-judul">
  <h1>Daftar Toko</h1>
  <a href="<?= site_url('admin/stores/form') ?>" class="btn btn-primary">Tambah toko</a>
</div>

<?php
  $ci     = get_instance();
  $filter = isset($filter) ? $filter : '';
  $kelas  = array('aktif' => 'is-ok', 'menunggu' => 'is-wait', 'ditolak' => 'is-bad', 'nonaktif' => '');
?>
<nav class="toko-filter" aria-label="Saring status toko">
  <a href="<?= site_url('admin/stores') ?>" class="<?= $filter === '' ? 'is-aktif' : '' ?>">Semua</a>
  <?php foreach (Toko_model::LABEL_STATUS as $k => $label): ?>
    <a href="<?= site_url('admin/stores?status=' . $k) ?>" class="<?= $filter === $k ? 'is-aktif' : '' ?>"><?= $label ?></a>
  <?php endforeach; ?>
</nav>

<?php if ( ! $stores && $filter !== ''): ?>
  <div class="empty-state">
    <p class="empty-title">Tidak ada toko berstatus "<?= Toko_model::LABEL_STATUS[$filter] ?>"</p>
    <a href="<?= site_url('admin/stores') ?>" class="btn btn-secondary">Lihat semua toko</a>
  </div>
<?php elseif ( ! $stores): ?>
  <div class="empty-state">
    <p class="empty-title">Belum ada toko</p>
    <p class="hint mb-4">Buat toko pertama supaya katalog ada isinya.</p>
    <a href="<?= site_url('admin/stores/form') ?>" class="btn btn-primary">Tambah toko</a>
  </div>
<?php else: ?>
  <div class="panel-tabel-bungkus">
    <table class="panel-tabel">
      <thead>
        <tr>
          <th>Toko</th><th>Pemilik</th><th>Wilayah</th><th>Status</th><th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($stores as $s): ?>
        <tr>
          <td>
            <strong><?= html_escape($s['name']) ?></strong>
            <em><?= html_escape($s['phone']) ?></em>
          </td>
          <td><?= html_escape($s['email']) ?></td>
          <td>
            <?= html_escape($s['district_name']) ?>
            <em><?= html_escape($s['regency_name']) ?>, <?= html_escape($s['province_name']) ?></em>
          </td>
          <?php $st = $ci->toko_model->status($s); ?>
          <td>
            <span class="badge-status <?= $kelas[$st] ?>"><?= Toko_model::LABEL_STATUS[$st] ?></span>
            <?php if ( ! empty($s['status_alasan']) && $st !== 'aktif'): ?>
              <em class="toko-alasan">Alasan: <?= html_escape($s['status_alasan']) ?></em>
            <?php endif; ?>
          </td>
          <td class="panel-aksi">
            <a href="<?= site_url('admin/stores/form/' . $s['id']) ?>">Ubah</a>
            <?php if ($st !== 'aktif'): ?>
              <?= form_open('admin/stores/setujui/' . $s['id'], array('class' => 'inline-form')) ?>
                <button type="submit" class="link-btn"><?= $st === 'nonaktif' ? 'Aktifkan' : 'Setujui' ?></button>
              <?= form_close() ?>
            <?php endif; ?>
            <?php if ($st === 'menunggu'): ?>
              <details class="toko-tolak">
                <summary class="link-btn is-bahaya">Tolak</summary>
                <?= form_open('admin/stores/tolak/' . $s['id']) ?>
                  <textarea name="alasan" rows="2" maxlength="255" required
                            placeholder="Misal: foto KTP buram, alamat tidak lengkap"></textarea>
                  <button type="submit" class="btn btn-sm btn-danger">Kirim penolakan</button>
                <?= form_close() ?>
              </details>
            <?php elseif ($st === 'aktif'): ?>
              <details class="toko-tolak">
                <summary class="link-btn is-bahaya">Nonaktifkan</summary>
                <?= form_open('admin/stores/nonaktifkan/' . $s['id']) ?>
                  <textarea name="alasan" rows="2" maxlength="255"
                            placeholder="Alasan (opsional, dikirim ke penjual)"></textarea>
                  <button type="submit" class="btn btn-sm btn-danger">Nonaktifkan toko</button>
                <?= form_close() ?>
              </details>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
