/* SIPA Alkes - perilaku antarmuka: konfirmasi, toast, notifikasi, keranjang, animasi */
(function () {
  'use strict';

  const body = document.body;
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));

  // ---------- Tombol lihat/sembunyikan password ----------
  document.addEventListener('click', function (e) {
    const btn = e.target.closest('.pw-toggle');
    if (!btn) return;
    const input = btn.closest('.input-group').querySelector('input');
    const tampil = input.type === 'password';
    input.type = tampil ? 'text' : 'password';
    btn.querySelector('i').className = tampil ? 'bi bi-eye-slash' : 'bi bi-eye';
    btn.setAttribute('aria-label', tampil ? 'Sembunyikan password' : 'Lihat password');
  });

  // ---------- Pratinjau gambar sebelum diunggah (+ batas 2 MB) ----------
  document.addEventListener('change', function (e) {
    const f = e.target;
    if (!f.matches || !f.matches('input[type=file][data-preview]')) return;
    const file = f.files[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
      toast('Ukuran gambar maksimal 2 MB.', 'danger');
      f.value = '';
      return;
    }
    const img = document.querySelector(f.dataset.preview);
    if (img) { img.src = URL.createObjectURL(file); img.classList.remove('d-none'); }
    const ph = f.dataset.placeholder && document.querySelector(f.dataset.placeholder);
    if (ph) ph.classList.add('d-none');
  });

  // ---------- Toast ----------
  const ikonToast = { success: 'bi-check-circle-fill', danger: 'bi-x-circle-fill', warning: 'bi-exclamation-triangle-fill', info: 'bi-bell-fill' };
  function toast(pesan, tipe, opsi) {
    const stack = $('#toastStack');
    if (!stack) return;
    opsi = opsi || {};
    const el = document.createElement('div');
    el.className = 'app-toast t-' + (tipe || 'success');
    el.setAttribute('role', 'status');
    const ikon = document.createElement('i');
    ikon.className = 'bi ' + (ikonToast[tipe || 'success'] || ikonToast.success);
    const teks = document.createElement('div');
    teks.className = 'app-toast-text';
    if (opsi.judul) {
      const j = document.createElement('strong');
      j.textContent = opsi.judul;
      teks.appendChild(j);
    }
    const p = document.createElement('span');
    p.textContent = pesan;
    teks.appendChild(p);
    const x = document.createElement('button');
    x.type = 'button'; x.className = 'app-toast-x'; x.setAttribute('aria-label', 'Tutup');
    x.innerHTML = '<i class="bi bi-x"></i>';
    el.append(ikon, teks, x);
    if (opsi.tautan) {
      el.classList.add('is-link');
      teks.addEventListener('click', function () { location.href = opsi.tautan; });
    }
    stack.appendChild(el);
    const tutup = function () {
      if (el.classList.contains('out')) return;
      el.classList.add('out');
      setTimeout(function () { el.remove(); }, reduce ? 0 : 260);
    };
    x.addEventListener('click', tutup);
    setTimeout(tutup, opsi.lama || 4800);
  }
  window.SIPA = { toast: toast };

  const flashSukses = $('#flashSukses');
  if (flashSukses) toast(flashSukses.dataset.msg, 'success');

  // ---------- Dialog konfirmasi "Apakah Anda yakin?" ----------
  const cfm = $('#cfm');
  let cfmCallback = null, cfmFokus = null;

  function tutupKonfirmasi() {
    if (!cfm) return;
    cfm.classList.remove('show');
    setTimeout(function () { cfm.hidden = true; }, reduce ? 0 : 200);
    cfmCallback = null;
    if (cfmFokus && cfmFokus.focus) cfmFokus.focus();
  }
  function konfirmasi(opsi, aksiYa) {
    if (!cfm) { if (window.confirm(opsi.pesan || 'Apakah Anda yakin?')) aksiYa(); return; }
    $('#cfmJudul').textContent = opsi.judul || 'Apakah Anda yakin?';
    $('#cfmPesan').textContent = opsi.pesan || '';
    const ya = $('#cfmYa');
    ya.textContent = opsi.tombol || 'Ya';
    ya.className = 'btn ' + (opsi.bahaya ? 'btn-danger' : 'btn-brand');
    cfm.classList.toggle('is-danger', !!opsi.bahaya);
    $('#cfmIcon').innerHTML = '<i class="bi ' + (opsi.bahaya ? 'bi-exclamation-lg' : 'bi-question-lg') + '"></i>';
    cfmCallback = aksiYa;
    cfmFokus = document.activeElement;
    cfm.hidden = false;
    void cfm.offsetWidth;            // paksa reflow supaya animasi masuk berjalan
    cfm.classList.add('show');
    ya.focus();
  }
  window.SIPA.konfirmasi = konfirmasi;

  if (cfm) {
    cfm.addEventListener('click', function (e) { if (e.target.closest('[data-cfm-batal]')) tutupKonfirmasi(); });
    $('#cfmYa').addEventListener('click', function () {
      const fn = cfmCallback;
      cfm.classList.remove('show'); cfm.hidden = true; cfmCallback = null;
      if (fn) fn();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !cfm.hidden) tutupKonfirmasi(); });
  }

  // Semua form ber-atribut data-konfirmasi minta persetujuan dulu sebelum dikirim
  document.addEventListener('submit', function (e) {
    const f = e.target;
    if (!f.matches || !f.dataset || f.dataset.konfirmasi === undefined) return;
    if (f.dataset.sudahYakin === '1') return;
    e.preventDefault();
    konfirmasi({
      judul: f.dataset.judul,
      pesan: f.dataset.konfirmasi,
      tombol: f.dataset.tombol,
      bahaya: f.hasAttribute('data-bahaya')
    }, function () {
      f.dataset.sudahYakin = '1';
      HTMLFormElement.prototype.submit.call(f);
    });
  }, true);

  // ---------- Stepper jumlah (kartu alat di halaman Stok) ----------
  document.addEventListener('click', function (e) {
    const b = e.target.closest('[data-qty-local] [data-step]');
    if (!b) return;
    const wrap = b.closest('[data-qty-local]');
    const inp = wrap.querySelector('input');
    const baru = Math.min(+inp.max || 99, Math.max(+inp.min || 1, (+inp.value || 1) + (+b.dataset.step)));
    if (baru === +inp.value) { wrap.classList.remove('shake'); void wrap.offsetWidth; wrap.classList.add('shake'); }
    inp.value = baru;
  });

  // ---------- Keranjang ----------
  function setKeranjang(n) {
    const bdg = $('#cartBadge');
    if (!bdg) return;
    bdg.textContent = n;
    bdg.classList.toggle('d-none', !n);
    bdg.classList.remove('pop'); void bdg.offsetWidth; bdg.classList.add('pop');
    const btn = $('#cartBtn');
    if (btn) { btn.classList.remove('bump'); void btn.offsetWidth; btn.classList.add('bump'); }
  }
  // Gambar alat "terbang" ke ikon keranjang
  function terbangKeKeranjang(dariEl) {
    const tujuan = $('#cartBtn');
    if (reduce || !dariEl || !tujuan) return;
    const a = dariEl.getBoundingClientRect(), t = tujuan.getBoundingClientRect();
    const dot = document.createElement('div');
    dot.className = 'fly-dot';
    const ukuran = 44;
    dot.style.cssText = 'left:' + (a.left + a.width / 2 - ukuran / 2) + 'px;top:' + (a.top + a.height / 2 - ukuran / 2) + 'px;width:' + ukuran + 'px;height:' + ukuran + 'px;';
    dot.innerHTML = '<i class="bi bi-heart-pulse-fill"></i>';
    document.body.appendChild(dot);
    const dx = (t.left + t.width / 2) - (a.left + a.width / 2);
    const dy = (t.top + t.height / 2) - (a.top + a.height / 2);
    const anim = dot.animate([
      { transform: 'translate(0,0) scale(1)', opacity: 1 },
      { transform: 'translate(' + dx * 0.5 + 'px,' + (dy * 0.5 - 70) + 'px) scale(.8)', opacity: 1, offset: .55 },
      { transform: 'translate(' + dx + 'px,' + dy + 'px) scale(.25)', opacity: .2 }
    ], { duration: 720, easing: 'cubic-bezier(.4,0,.2,1)' });
    anim.onfinish = function () { dot.remove(); };
  }

  document.addEventListener('submit', async function (e) {
    const f = e.target;
    if (!f.matches || !f.matches('[data-add-cart]')) return;
    e.preventDefault();
    const btn = f.querySelector('.btn-cart');
    const awal = btn.innerHTML;
    btn.disabled = true;
    const fd = new FormData(f);
    fd.append('ajax', '1');
    try {
      const r = await fetch(f.action, { method: 'POST', body: fd, credentials: 'same-origin' });
      const d = await r.json().catch(function () { return {}; });
      if (r.status === 419) throw new Error('Sesi berakhir. Muat ulang halaman lalu coba lagi.');
      if (!r.ok || !d.ok) throw new Error(d.pesan || 'Gagal menambah ke keranjang.');
      terbangKeKeranjang(f.closest('.alat-card') ? f.closest('.alat-card').querySelector('.alat-img, .alat-ph') : btn);
      setTimeout(function () { setKeranjang(d.jumlah); }, reduce ? 0 : 600);
      toast(d.pesan, 'success', { tautan: 'keranjang.php' });
      btn.classList.add('is-done');
      btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Masuk keranjang';
      setTimeout(function () { btn.classList.remove('is-done'); btn.innerHTML = awal; btn.disabled = false; }, 1600);
    } catch (err) {
      toast(err.message === 'Failed to fetch' ? 'Tidak bisa terhubung ke server.' : err.message, 'danger');
      btn.innerHTML = awal; btn.disabled = false;
    }
  });

  // ---------- Notifikasi (lonceng + toast) ----------
  const bell = $('#bellBtn');
  if (bell) {
    const uid = body.dataset.uid;
    const kunci = 'sipa_notif_terakhir_' + uid;
    const csrf = body.dataset.csrf;
    const badge = $('#bellBadge'), list = $('#notifList');
    let pertama = true, belumSebelumnya = 0, audio = null, sudahInteraksi = false;

    document.addEventListener('pointerdown', function () { sudahInteraksi = true; }, { once: true });

    function bunyi() {
      if (!sudahInteraksi || (body.dataset.role !== 'admin' && body.dataset.role !== 'atasan')) return;
      try {
        audio = audio || new (window.AudioContext || window.webkitAudioContext)();
        const t0 = audio.currentTime;
        [[880, 0], [1175, .11]].forEach(function (n) {
          const o = audio.createOscillator(), g = audio.createGain();
          o.type = 'sine'; o.frequency.value = n[0];
          g.gain.setValueAtTime(0.0001, t0 + n[1]);
          g.gain.exponentialRampToValueAtTime(0.08, t0 + n[1] + 0.02);
          g.gain.exponentialRampToValueAtTime(0.0001, t0 + n[1] + 0.22);
          o.connect(g); g.connect(audio.destination);
          o.start(t0 + n[1]); o.stop(t0 + n[1] + 0.25);
        });
      } catch (err) { /* suara bersifat tambahan */ }
    }

    const ikonTipe = {
      pinjam_baru: 'bi-bag-plus', kembali_diajukan: 'bi-arrow-return-left',
      setuju: 'bi-check-circle', tolak: 'bi-x-circle',
      kembali_setuju: 'bi-check2-all', kembali_tolak: 'bi-exclamation-circle',
      butuh_persetujuan: 'bi-patch-check', invoice: 'bi-receipt', putusan_atasan: 'bi-person-check'
    };

    function gambar(d) {
      // lencana lonceng
      badge.textContent = d.belum > 99 ? '99+' : d.belum;
      badge.classList.toggle('d-none', !d.belum);
      if (d.belum > belumSebelumnya && !pertama) {
        bell.classList.remove('ring'); void bell.offsetWidth; bell.classList.add('ring');
        badge.classList.remove('pop'); void badge.offsetWidth; badge.classList.add('pop');
        bunyi();
      }
      belumSebelumnya = d.belum;
      document.title = (d.belum ? '(' + d.belum + ') ' : '') + document.title.replace(/^\(\d+\)\s/, '');

      // daftar
      list.innerHTML = '';
      if (!d.items.length) {
        const li = document.createElement('li');
        li.className = 'notif-empty';
        li.innerHTML = '<i class="bi bi-bell-slash d-block fs-3 mb-1 opacity-50"></i>Belum ada notifikasi.';
        list.appendChild(li);
      }
      d.items.forEach(function (n) {
        const li = document.createElement('li');
        li.className = 'notif-item' + (n.dibaca ? '' : ' unread');
        li.innerHTML = '<span class="notif-ico"><i class="bi ' + (ikonTipe[n.tipe] || 'bi-bell') + '"></i></span>' +
          '<div class="notif-body"><div class="notif-t"></div><div class="notif-m"></div><div class="notif-w"></div></div>';
        li.querySelector('.notif-t').textContent = n.judul;
        li.querySelector('.notif-m').textContent = n.pesan;
        li.querySelector('.notif-w').textContent = n.waktu;
        li.addEventListener('click', async function () {
          if (!n.dibaca) await kirim('baca', { id: n.id });
          if (n.tautan) location.href = n.tautan;
        });
        list.appendChild(li);
      });

      // lencana menu samping (admin)
      $$('[data-badge]').forEach(function (el) {
        const v = (d.lencana || {})[el.dataset.badge] || 0;
        const lama = el.textContent;
        el.textContent = v;
        el.classList.toggle('d-none', !v);
        if (v && String(v) !== lama) { el.classList.remove('pop'); void el.offsetWidth; el.classList.add('pop'); }
      });

      // toast untuk notifikasi baru yang belum pernah ditampilkan di browser ini
      const terakhir = +(localStorage.getItem(kunci) || 0);
      const baru = d.items.filter(function (n) { return !n.dibaca && n.id > terakhir; }).reverse();
      if (d.items.length) localStorage.setItem(kunci, Math.max(terakhir, d.items[0].id));
      baru.slice(-3).forEach(function (n) {
        toast(n.pesan, 'info', { judul: n.judul, tautan: n.tautan || undefined, lama: 7000 });
      });
      pertama = false;
    }

    async function kirim(aksi, extra) {
      const fd = new FormData();
      fd.append('aksi', aksi); fd.append('csrf', csrf);
      Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
      try {
        const r = await fetch('notif.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        if (r.ok) gambar(await r.json());
      } catch (err) { /* jaringan putus: coba lagi pada polling berikutnya */ }
    }
    async function cek() {
      if (document.hidden) return;
      try {
        const r = await fetch('notif.php?aksi=cek', { credentials: 'same-origin', cache: 'no-store' });
        if (r.status === 401) { location.href = 'login.php'; return; }
        if (r.ok) gambar(await r.json());
      } catch (err) { /* abaikan */ }
    }

    $('#notifReadAll').addEventListener('click', function () { kirim('baca_semua'); });
    cek();
    setInterval(cek, 12000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) cek(); });
  }

  // ---------- Angka naik (dashboard) ----------
  $$('[data-count]').forEach(function (el) {
    const target = parseInt(el.dataset.count, 10) || 0;
    if (reduce || target === 0) { el.textContent = target; return; }
    const durasi = 900, mulai = performance.now();
    function langkah(t) {
      const p = Math.min(1, (t - mulai) / durasi);
      el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3)));
      if (p < 1) requestAnimationFrame(langkah);
    }
    requestAnimationFrame(langkah);
  });

  // ---------- Muncul saat di-scroll (beranda) ----------
  const reveal = $$('[data-reveal]');
  if (reveal.length) {
    if (reduce || !('IntersectionObserver' in window)) {
      reveal.forEach(function (el) { el.classList.add('in'); });
    } else {
      const io = new IntersectionObserver(function (es) {
        es.forEach(function (en) {
          if (!en.isIntersecting) return;
          const el = en.target;
          el.classList.add('in');
          io.unobserve(el);
          // Setelah selesai muncul, lepas penanda supaya efek hover kartu kembali normal
          const lepas = function () { el.removeAttribute('data-reveal'); };
          el.addEventListener('transitionend', function h(ev) {
            if (ev.propertyName === 'opacity') { el.removeEventListener('transitionend', h); lepas(); }
          });
          setTimeout(lepas, 1800);
        });
      }, { threshold: .12, rootMargin: '0px 0px -40px 0px' });
      reveal.forEach(function (el) { io.observe(el); });
    }
  }
})();
