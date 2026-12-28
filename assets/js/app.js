// HaloMedcen — interaksi kecil di sisi browser
(function () {
  var notifDetik = parseInt(document.body.dataset.notifDetik || '300', 10);

  // ---------- Hitung mundur durasi konsultasi ----------
  document.querySelectorAll('[data-countdown]').forEach(function (el) {
    var s = parseInt(el.dataset.countdown, 10);
    function tick() {
      if (s <= 0) {
        el.textContent = 'Waktu habis';
        el.classList.add('expired');
        document.querySelectorAll('[data-disable-on-expire]').forEach(function (b) {
          b.classList.add('disabled');
          b.removeAttribute('href');
          b.textContent = 'Waktu konsultasi habis';
        });
        return;
      }
      var m = Math.floor(s / 60), r = s % 60;
      el.textContent = String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
      el.classList.toggle('warning', s <= notifDetik);
      s--;
      setTimeout(tick, 1000);
    }
    tick();
  });

  // ---------- Resep: tambah / hapus baris obat ----------
  var addBtn = document.getElementById('add-obat');
  if (addBtn) {
    addBtn.addEventListener('click', function () {
      var row = document.querySelector('.obat-row').cloneNode(true);
      row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
      row.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
      document.getElementById('obat-list').appendChild(row);
    });
  }
  document.addEventListener('click', function (e) {
    if (e.target.classList.contains('remove-obat')) {
      var rows = document.querySelectorAll('.obat-row');
      if (rows.length > 1) e.target.closest('.obat-row').remove();
      else rows[0].querySelectorAll('input, select').forEach(function (i) { i.value = i.tagName === 'SELECT' ? '0' : ''; });
    }
  });

  // ---------- Dokter: surat hanya untuk tindak lanjut "online" ----------
  var chk = document.getElementById('terbitkan_surat');
  var suratSection = document.getElementById('surat-section');
  function updSurat() {
    var t = document.querySelector('input[name="tindak_lanjut"]:checked');
    if (suratSection) suratSection.hidden = !t || t.value !== 'online';
    if (chk) document.getElementById('surat-fields').hidden = !chk.checked;
    var wajib = document.querySelector('[data-wajib-surat]');
    if (wajib) wajib.required = !!(chk && chk.checked && t && t.value === 'online');
  }
  if (chk) chk.addEventListener('change', updSurat);
  document.querySelectorAll('input[name="tindak_lanjut"]').forEach(function (r) { r.addEventListener('change', updSurat); });
  updSurat();

  // ---------- Daftar / profil: nomor BPJS hanya jika "Ya" ----------
  var bpjsGroup = document.querySelector('[data-bpjs-toggle]');
  if (bpjsGroup) {
    var bpjsField = document.querySelector('[data-bpjs-field]');
    var updBpjs = function () {
      var v = document.querySelector('input[name="bpjs"]:checked');
      var ya = v && v.value === '1';
      bpjsField.hidden = !ya;
      bpjsField.querySelector('input').required = ya;
    };
    bpjsGroup.addEventListener('change', updBpjs);
    updBpjs();
  }

  // ---------- Booking: pratinjau triase ----------
  var formBooking = document.getElementById('form-booking');
  if (formBooking) {
    var box = document.getElementById('triase-hasil');
    var chatOpt = formBooking.querySelector('[data-metode="chat"]');
    var btn = document.getElementById('btn-booking');
    var info = {
      hijau: ['Hijau · Ringan', 'Konsultasi bisa lewat chat atau video call.'],
      kuning: ['Kuning · Sedang', 'Wajib video call. Dokter akan memutuskan surat izin atau meminta Anda datang ke Medical Center.'],
      merah: ['Merah · Berat', 'Kondisi ini tidak dapat ditangani online. Tekan tombol di bawah untuk melihat arahan penanganan segera.']
    };
    var rank = { hijau: 1, kuning: 2, merah: 3 };
    var updTriase = function () {
      var lvl = '';
      formBooking.querySelectorAll('input[name="gejala[]"]:checked').forEach(function (c) {
        if (!lvl || rank[c.dataset.level] > rank[lvl]) lvl = c.dataset.level;
      });
      box.hidden = !lvl;
      box.className = 'triase-hasil' + (lvl ? ' t-' + lvl : '');
      if (lvl) box.innerHTML = '<b>Hasil triase: ' + info[lvl][0] + '</b><br>' + info[lvl][1];

      var chatInput = chatOpt.querySelector('input');
      chatInput.disabled = lvl === 'kuning';
      chatOpt.classList.toggle('disabled', lvl === 'kuning');
      if (lvl === 'kuning' && chatInput.checked) chatInput.checked = false;

      var darurat = lvl === 'merah';
      btn.formNoValidate = darurat;
      btn.textContent = darurat ? 'Lihat arahan penanganan segera' : 'Konfirmasi booking';
      btn.classList.toggle('btn-danger', darurat);
      btn.classList.toggle('btn-primary', !darurat);
    };
    formBooking.addEventListener('change', updTriase);
    updTriase();
  }

  // ---------- Admin: tampilkan dokter sesuai poli, maksimal 3 ----------
  var pilihPoli = document.getElementById('pilih-poli');
  if (pilihPoli) {
    var list = document.querySelector('.check-list[data-max]');
    var max = parseInt(list.dataset.max, 10);
    var updPoli = function () {
      list.querySelectorAll('label[data-poli]').forEach(function (l) {
        var cocok = l.dataset.poli === pilihPoli.value;
        l.hidden = !cocok;
        if (!cocok) l.querySelector('input').checked = false;
      });
      updMax();
    };
    var updMax = function () {
      var n = list.querySelectorAll('input:checked').length;
      list.querySelectorAll('input').forEach(function (i) { i.disabled = !i.checked && n >= max; });
    };
    pilihPoli.addEventListener('change', updPoli);
    list.addEventListener('change', updMax);
    updPoli();
  }

  // ---------- Muat ulang otomatis & konfirmasi ----------
  var rf = document.querySelector('[data-autorefresh]');
  if (rf) setTimeout(function () { location.reload(); }, parseInt(rf.dataset.autorefresh, 10) * 1000);

  document.addEventListener('submit', function (e) {
    var msg = e.target.dataset.confirm;
    if (msg && !confirm(msg)) e.preventDefault();
  });

  // ---------- Daftar: email ITS otomatis dari NRP ----------
  var emailIts = document.getElementById('email-its');
  var nrpInput = document.querySelector('input[name="nrp"]');
  if (emailIts && nrpInput) {
    nrpInput.addEventListener('input', function () {
      emailIts.value = (nrpInput.value.trim() || 'NRP') + '@' + emailIts.dataset.domain;
    });
  }

  // ---------- Pesan obat: kolom alamat hanya untuk "antar ke alamat" ----------
  var metodeObat = document.querySelector('[data-metode-obat]');
  if (metodeObat) {
    var fields = document.querySelector('[data-alamat-fields]');
    var updObat = function () {
      var v = document.querySelector('input[name="metode"]:checked');
      var kirim = !v || v.value === 'kirim';
      fields.hidden = !kirim;
      fields.querySelectorAll('input[name="penerima"], input[name="no_hp"], textarea[name="alamat"]').forEach(function (i) { i.required = kirim; });
    };
    metodeObat.addEventListener('change', updObat);
    updObat();
  }

  // ---------- Halaman gateway: pilih QRIS / transfer + hitung mundur ----------
  var gwTabs = document.querySelector('[data-gw-tabs]');
  if (gwTabs) {
    var updGw = function () {
      var v = gwTabs.querySelector('input:checked').value;
      document.querySelectorAll('[data-pane]').forEach(function (p) { p.hidden = p.dataset.pane !== v; });
      document.querySelector('[data-gw-metode]').value = v;
    };
    gwTabs.addEventListener('change', updGw);
    updGw();
  }
  var cdBayar = document.querySelector('[data-cd-bayar]');
  if (cdBayar) {
    var sb = parseInt(cdBayar.dataset.cdBayar, 10);
    var tickB = function () {
      cdBayar.textContent = Math.floor(sb / 60) + ':' + String(sb % 60).padStart(2, '0');
      if (sb-- > 0) setTimeout(tickB, 1000);
    };
    tickB();
  }

  // ---------- Salin nomor rekening ----------
  document.querySelectorAll('[data-salin]').forEach(function (b) {
    b.addEventListener('click', function () {
      var teks = b.dataset.salin;
      var ok = function () { b.textContent = 'Tersalin ✓'; setTimeout(function () { b.textContent = 'Salin'; }, 1500); };
      if (navigator.clipboard) navigator.clipboard.writeText(teks).then(ok, function () {});
    });
  });

  // ---------- Notifikasi sebelum sesi berakhir + pantau perubahan status ----------
  var statusUrl = document.body.dataset.statusUrl;
  if (!statusUrl) return;
  var watchEl = document.querySelector('[data-watch-id]');

  function storeGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function storeSet(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }

  function beep() {
    try {
      var ctx = new (window.AudioContext || window.webkitAudioContext)();
      [0, 0.35].forEach(function (t) {
        var o = ctx.createOscillator(), g = ctx.createGain();
        o.frequency.value = 880; o.connect(g); g.connect(ctx.destination);
        g.gain.setValueAtTime(0.2, ctx.currentTime + t);
        o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + 0.2);
      });
    } catch (e) {}
  }

  function toast(judul, pesan, link) {
    var area = document.getElementById('toast-area');
    var el = document.createElement('div');
    el.className = 'toast';
    el.innerHTML = '<b></b><p></p><div class="toast-actions"><a class="btn btn-primary btn-sm">Buka konsultasi</a><button class="btn btn-ghost btn-sm" type="button">Tutup</button></div>';
    el.querySelector('b').textContent = judul;
    el.querySelector('p').textContent = pesan;
    el.querySelector('a').href = link;
    el.querySelector('button').onclick = function () { el.remove(); };
    area.appendChild(el);
  }

  function labelDurasi(detik) {
    var m = Math.floor(detik / 60), s = detik % 60, out = [];
    if (m) out.push(m + ' menit');
    if (s || !m) out.push(s + ' detik');
    return out.join(' ');
  }

  function beritahu(k, jenis, durasi) {
    var key = 'hmc-notif-' + jenis + '-' + k.id + '-' + k.mulai;   // sekali per sesi konsultasi
    if (storeGet(key)) return;
    storeSet(key, '1');
    var judul = jenis === 'akhir' ? 'Waktu konsultasi habis' : 'Sisa waktu ' + labelDurasi(Math.max(1, k.sisa));
    var pesan = jenis === 'akhir'
      ? 'Sesi dengan ' + k.nama + ' (kode ' + k.kode + ') telah mencapai batas ' + labelDurasi(durasi) + '.'
      : 'Sesi dengan ' + k.nama + ' (kode ' + k.kode + ') akan segera berakhir. Mohon mulai menyimpulkan konsultasi.';
    toast(judul, pesan, k.url);
    beep();
    if ('Notification' in window && Notification.permission === 'granted') {
      var n = new Notification('HaloMedcen · ' + judul, { body: pesan, tag: key });
      n.onclick = function () { window.focus(); location.href = k.url; };
    }
  }

  var timers = {};
  function cek() {
    var url = statusUrl + (watchEl ? '?id=' + encodeURIComponent(watchEl.dataset.watchId) : '');
    fetch(url, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : { aktif: [] }; })
      .then(function (data) {
        // Muat ulang halaman konsultasi saat status berubah (mis. dokter memulai / menyelesaikan)
        if (watchEl && data.status && data.status !== watchEl.dataset.watchStatus) {
          location.reload();
          return;
        }
        var batas = data.notif_detik || 300;
        (data.aktif || []).forEach(function (k) {
          if (k.sisa <= 0) { beritahu(k, 'akhir', data.durasi_detik); return; }
          if (k.sisa <= batas) { beritahu(k, 'pengingat', data.durasi_detik); }
          else if (!timers[k.id]) {
            // cek ulang tepat saat sisa waktu = batas pengingat (polling tetap jalan sebagai cadangan)
            timers[k.id] = setTimeout(cek, (k.sisa - batas) * 1000 + 300);
          }
          if (!timers['akhir' + k.id]) {
            timers['akhir' + k.id] = setTimeout(cek, k.sisa * 1000 + 300);
          }
        });
      })
      .catch(function () {});
  }
  cek();
  setInterval(cek, 4000);

  document.querySelectorAll('[data-minta-notif]').forEach(function (b) {
    if (!('Notification' in window)) { b.hidden = true; return; }
    if (Notification.permission === 'granted') { b.textContent = '🔔 Notifikasi browser aktif'; b.disabled = true; }
    b.addEventListener('click', function () {
      Notification.requestPermission().then(function (p) {
        b.textContent = p === 'granted' ? '🔔 Notifikasi browser aktif' : 'Notifikasi diblokir browser';
        b.disabled = true;
      });
    });
  });
})();
