<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/auth.php';

check_login();

$user_id = $_SESSION['user_id'];
$class_id = $_POST['kelas'] ?? $_GET['kelas'] ?? null;
$mapel_id = $_POST['mapel'] ?? $_GET['mapel'] ?? null;
$target_kategori = $_POST['kategori'] ?? $_GET['kategori'] ?? 'uts';
if ($target_kategori === 'tambahan_uts') $target_kategori = 't_uts';
if ($target_kategori === 'tambahan_uas') $target_kategori = 't_uas';
if (!in_array($target_kategori, ['h_uts', 'uts', 't_uts', 'h_uas', 'uas', 't_uas'])) {
    $target_kategori = 'uts';
}

if (!$class_id || !$mapel_id) {
    header("Location: dashboard.php");
    exit();
}

// Ambil Info Kelas & Mapel
$stmt_info = $pdo->prepare("SELECT c.nama_kelas, s.nama_mapel FROM classes c, subjects s WHERE c.id = ? AND s.id = ?");
$stmt_info->execute([$class_id, $mapel_id]);
$info = $stmt_info->fetch(PDO::FETCH_ASSOC);

if (!$info) {
    header("Location: dashboard.php");
    exit();
}

// Cari ID Jadwal (schedule_id)
$stmt_sched = $pdo->prepare("
    SELECT ts.id, ts.user_id, ts.is_manual, u.nama_lengkap as nama_guru, u.role as owner_role
    FROM teaching_schedules ts
    LEFT JOIN users u ON ts.user_id = u.id
    WHERE ts.class_id = ? AND ts.subject_id = ?
");
$stmt_sched->execute([$class_id, $mapel_id]);
$schedule = $stmt_sched->fetch(PDO::FETCH_ASSOC);

if (!$schedule) {
    header("Location: dashboard.php?pesan=jadwal_tidak_ditemukan");
    exit();
}

$schedule_id = (int)$schedule['id'];

// Cek hak akses input nilai
if (!can_edit_schedule_grades($pdo, $user_id, $schedule_id)) {
    header("Location: dashboard.php?pesan=akses_ditolak");
    exit();
}

// Ambil daftar siswa beserta nilai saat ini
$stmt_siswa = $pdo->prepare("
    SELECT st.id, st.nis, st.nama, 
           g.h_uts, g.uts, g.tambahan_uts, g.h_uas, g.uas, g.tambahan_uas
    FROM students st 
    LEFT JOIN grades g ON g.student_id = st.id AND g.schedule_id = ? 
    WHERE st.class_id = ? 
    ORDER BY st.nama ASC
");
$stmt_siswa->execute([$schedule_id, $class_id]);
$students = $stmt_siswa->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Input Nilai: " . htmlspecialchars($info['nama_kelas']) . " - EduScore";
$page_heading = htmlspecialchars($info['nama_kelas']) . " - " . htmlspecialchars($info['nama_mapel']);
require_once '../components/header.php'; 
?>

<main class="max-w-6xl mx-auto w-full p-4 md:p-8 flex flex-col gap-6">
    
    <!-- Top Action & Informasi Kelas -->
    <div class="bg-surface-card p-5 rounded-xl border border-border-main shadow-xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="text-xs font-semibold text-text-muted uppercase tracking-wider">Entri Nilai Kelas</span>
                <span class="text-slate-300">•</span>
                <span class="text-xs font-bold text-primary"><?= htmlspecialchars($info['nama_kelas']) ?></span>
                <?php if (empty($schedule['user_id'])): ?>
                    <span class="text-slate-300">•</span>
                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-rose-50 text-rose-700 border border-rose-200">
                        Belum Ada Guru (Slot Terbuka)
                    </span>
                <?php elseif ($schedule['owner_role'] === 'admin' || (int)($schedule['is_manual'] ?? 0) === 1): ?>
                    <span class="text-slate-300">•</span>
                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 border border-amber-200">
                        Entri Manual (Disetor)
                    </span>
                <?php elseif (!empty($schedule['nama_guru'])): ?>
                    <span class="text-slate-300">•</span>
                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200">
                        Pengampu: <?= htmlspecialchars($schedule['nama_guru']) ?>
                    </span>
                <?php endif; ?>
            </div>
            <h2 class="text-lg font-bold text-text-main mt-0.5"><?= htmlspecialchars($info['nama_mapel']) ?></h2>
            <p class="text-xs text-text-muted">Total <?= count($students) ?> siswa terdaftar. Nilai langsung tersimpan saat menekan tombol simpan.</p>
        </div>
        
        <div class="flex items-center gap-3 w-full sm:w-auto">
            <button form="formNilai" type="submit" class="w-full sm:w-auto bg-primary hover:bg-primary-hover text-white px-5 py-2.5 rounded-lg text-xs font-semibold shadow-xs transition-colors flex items-center justify-center gap-2 min-h-[44px]">
                <span class="material-symbols-outlined text-base">save</span> Simpan Semua Nilai
            </button>
        </div>
    </div>

    <!-- Toolbar: Cari Siswa, Target Kolom, & Paste Nilai -->
    <div class="bg-surface-card p-4 rounded-xl border border-border-main shadow-xs flex flex-col md:flex-row gap-3 items-stretch md:items-center">
        <div class="relative flex-1">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-text-muted text-base">search</span>
            <input type="text" id="cariSiswa" autofocus enterkeyhint="search" class="w-full bg-white border border-slate-300 focus:ring-2 focus:ring-primary/20 focus:border-primary rounded-lg pl-9 pr-3.5 py-2.5 text-xs font-medium placeholder:text-slate-400 min-h-[44px]" placeholder="Ketik nama siswa lalu Enter untuk fokus...">
        </div>
        
        <div class="mobile-hide-on-search flex items-center gap-2 flex-1 md:max-w-xs">
            <label for="targetKolom" class="text-xs font-semibold text-text-muted whitespace-nowrap">Target:</label>
            <select id="targetKolom" name="kategori" form="formNilai" class="w-full bg-white border border-slate-300 focus:ring-2 focus:ring-primary/20 focus:border-primary rounded-lg px-3 py-2 text-xs font-semibold text-text-main cursor-pointer min-h-[44px]">
                <option value="h_uts" <?= $target_kategori === 'h_uts' ? 'selected' : '' ?>>Harian UTS (H.UTS)</option>
                <option value="uts" <?= $target_kategori === 'uts' ? 'selected' : '' ?>>Ujian Tengah Semester (UTS)</option>
                <option value="t_uts" <?= $target_kategori === 't_uts' ? 'selected' : '' ?>>Tambahan / Remedial UTS</option>
                <option value="h_uas" <?= $target_kategori === 'h_uas' ? 'selected' : '' ?>>Harian UAS (H.UAS)</option>
                <option value="uas" <?= $target_kategori === 'uas' ? 'selected' : '' ?>>Ujian Akhir Semester (UAS)</option>
                <option value="t_uas" <?= $target_kategori === 't_uas' ? 'selected' : '' ?>>Tambahan / Remedial UAS</option>
            </select>
        </div>

        <button type="button" id="btnIsi100" onclick="isiSeratusSemua()" class="mobile-hide-on-search px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-text-main text-xs font-semibold transition-colors min-h-[44px] inline-flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0">
            <span class="material-symbols-outlined text-base text-primary">done_all</span>
            <span>Isi 100 Semua</span>
        </button>

        <div class="mobile-hide-on-search flex-1 md:max-w-xs relative">
            <textarea id="pasteBox" rows="1" class="w-full bg-slate-50 border-dashed border border-slate-300 focus:border-primary focus:bg-white rounded-lg text-xs p-2 text-center font-mono placeholder:text-slate-400 min-h-[44px] resize-none" placeholder="Klik & Tempel (Ctrl+V) deret nilai..."></textarea>
        </div>
    </div>

    <!-- Opsi Penyesuaian Urutan Excel -->
    <div class="mobile-hide-on-search bg-surface-card rounded-xl border border-border-main shadow-xs overflow-hidden">
        <button type="button" onclick="document.getElementById('syncArea').classList.toggle('hidden')" class="w-full px-4 py-3 min-h-[44px] flex justify-between items-center text-text-main font-semibold text-xs hover:bg-slate-50 transition-colors border-b border-transparent focus-ring">
            <div class="flex items-center gap-2 text-text-muted">
                <span class="material-symbols-outlined text-base text-primary">sync_alt</span> 
                <span>Sinkronisasi Urutan Siswa dengan Lembar Excel</span>
            </div>
            <span class="material-symbols-outlined text-text-muted text-base">expand_more</span>
        </button>
        <div id="syncArea" class="hidden p-4 bg-slate-50/50 border-t border-border-main flex flex-col gap-3">
            <label for="excelNames" class="text-xs font-semibold text-text-muted">Tempel daftar nama siswa dari kolom Excel di bawah:</label>
            <textarea id="excelNames" rows="3" class="w-full bg-white text-xs rounded-lg border border-slate-300 p-2.5 font-mono focus:ring-2 focus:ring-primary/20 focus:border-primary" placeholder="Budi Santoso&#10;Citra Lestari&#10;Dewi Anggraeni..."></textarea>
            <div class="flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-2">
                <button type="button" onclick="hapusMemori()" class="text-danger text-xs font-semibold hover:underline py-2 text-center sm:text-left">Reset Urutan Abjad Asli</button>
                <button type="button" onclick="sesuaikanUrutan(false)" class="bg-primary hover:bg-primary-hover text-white px-4 py-2.5 rounded-lg text-xs font-semibold shadow-xs transition-colors min-h-[44px] inline-flex items-center justify-center">Sesuaikan Urutan Tabel</button>
            </div>
            <div id="warningBox" class="hidden bg-danger-subtle text-danger text-xs p-3 rounded-lg border border-danger/20 font-medium"></div>
        </div>
    </div>

    <!-- Tabel Pengisian Nilai -->
    <form id="formNilai" action="proses_simpan_data.php" method="POST" class="bg-surface-card rounded-xl shadow-xs border border-border-main overflow-hidden">
        <input type="hidden" name="schedule_id" value="<?= $schedule_id ?>">
        <input type="hidden" name="class_id" value="<?= $class_id ?>">
        
        <div class="overflow-x-auto custom-scroll">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 text-text-muted uppercase text-[11px] font-semibold tracking-wider border-b border-border-main">
                        <th class="p-3 font-semibold border-r border-border-main sticky left-0 z-20 bg-slate-50 min-w-[140px] md:min-w-[180px] shadow-xs">
                            Nama Siswa
                        </th>
                        <th class="kolom-dinamis kolom-h_uts p-2.5 font-semibold border-r border-border-main text-center w-[85px]">H.UTS</th>
                        <th class="kolom-dinamis kolom-uts p-2.5 font-semibold border-r border-border-main text-center w-[85px]">UTS</th>
                        <th class="kolom-dinamis kolom-t_uts p-2.5 font-semibold border-r border-border-main text-center w-[85px] bg-primary-subtle/40 text-primary">T.UTS</th>
                        <th class="kolom-dinamis kolom-h_uas p-2.5 font-semibold border-r border-border-main text-center w-[85px]">H.UAS</th>
                        <th class="kolom-dinamis kolom-uas p-2.5 font-semibold border-r border-border-main text-center w-[85px]">UAS</th>
                        <th class="kolom-dinamis kolom-t_uas p-2.5 font-semibold text-center w-[85px] bg-primary-subtle/40 text-primary">T.UAS</th>
                    </tr>
                </thead>
                <tbody id="tabelNilai" class="divide-y divide-border-main">
                    <?php if (empty($students)): ?>
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-text-muted text-xs">
                                Belum ada siswa yang ditempatkan di kelas ini. Silakan tambahkan siswa terlebih dahulu di menu Data Siswa.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($students as $index => $s): ?>
                        <tr class="hover:bg-slate-50 transition-colors data-row" data-index="<?= $index ?>" data-nama="<?= htmlspecialchars(strtolower(trim($s['nama']))) ?>">
                            <td class="p-3 border-r border-border-main font-semibold text-text-main sticky left-0 z-10 bg-surface-card truncate max-w-[140px] md:max-w-[180px] student-name shadow-xs" title="<?= htmlspecialchars($s['nama']) ?>">
                                <?= htmlspecialchars($s['nama']) ?>
                            </td>
                            
                            <td class="kolom-dinamis kolom-h_uts p-1 border-r border-border-main">
                                <input type="number" step="any" min="0" max="100" name="n_h_uts[<?= $s['id'] ?>]" value="<?= htmlspecialchars((string)($s['h_uts'] ?? '')) ?>" data-col="h_uts" data-row="<?= $index ?>" class="nilai-input input-h_uts w-full p-2 bg-transparent text-center font-semibold text-text-main border-0 focus:ring-2 focus:ring-primary/20 focus:bg-white rounded tabular-nums" placeholder="-">
                            </td>
                            <td class="kolom-dinamis kolom-uts p-1 border-r border-border-main">
                                <input type="number" step="any" min="0" max="100" name="n_uts[<?= $s['id'] ?>]" value="<?= $s['uts'] ?>" data-col="uts" data-row="<?= $index ?>" class="nilai-input input-uts w-full p-2 bg-transparent text-center font-semibold text-text-main border-0 focus:ring-2 focus:ring-primary/20 focus:bg-white rounded tabular-nums" placeholder="-">
                            </td>
                            <td class="kolom-dinamis kolom-t_uts p-1 border-r border-border-main bg-primary-subtle/10">
                                <input type="number" step="any" min="0" max="100" name="n_t_uts[<?= $s['id'] ?>]" value="<?= $s['tambahan_uts'] ?>" data-col="t_uts" data-row="<?= $index ?>" class="nilai-input input-t_uts w-full p-2 bg-transparent text-center font-bold text-primary border-0 focus:ring-2 focus:ring-primary/20 focus:bg-white rounded tabular-nums" placeholder="-">
                            </td>
                            
                            <td class="kolom-dinamis kolom-h_uas p-1 border-r border-border-main">
                                <input type="number" step="any" min="0" max="100" name="n_h_uas[<?= $s['id'] ?>]" value="<?= htmlspecialchars((string)($s['h_uas'] ?? '')) ?>" data-col="h_uas" data-row="<?= $index ?>" class="nilai-input input-h_uas w-full p-2 bg-transparent text-center font-semibold text-text-main border-0 focus:ring-2 focus:ring-primary/20 focus:bg-white rounded tabular-nums" placeholder="-">
                            </td>
                            <td class="kolom-dinamis kolom-uas p-1 border-r border-border-main">
                                <input type="number" step="any" min="0" max="100" name="n_uas[<?= $s['id'] ?>]" value="<?= $s['uas'] ?>" data-col="uas" data-row="<?= $index ?>" class="nilai-input input-uas w-full p-2 bg-transparent text-center font-semibold text-text-main border-0 focus:ring-2 focus:ring-primary/20 focus:bg-white rounded tabular-nums" placeholder="-">
                            </td>
                            <td class="kolom-dinamis kolom-t_uas p-1 bg-primary-subtle/10">
                                <input type="number" step="any" min="0" max="100" name="n_t_uas[<?= $s['id'] ?>]" value="<?= $s['tambahan_uas'] ?>" data-col="t_uas" data-row="<?= $index ?>" class="nilai-input input-t_uas w-full p-2 bg-transparent text-center font-bold text-primary border-0 focus:ring-2 focus:ring-primary/20 focus:bg-white rounded tabular-nums" placeholder="-">
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="p-4 bg-slate-50 border-t border-border-main flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-3">
            <span class="text-xs text-text-muted text-center sm:text-left">Gunakan tombol panah keyboard atau Enter untuk berpindah baris nilai.</span>
            <button type="submit" class="bg-primary hover:bg-primary-hover text-white px-5 py-2.5 rounded-lg text-xs font-semibold shadow-xs transition-colors min-h-[44px] inline-flex items-center justify-center">
                Simpan Semua Nilai
            </button>
        </div>
    </form>

    <!-- Tombol Cepat Mobile: Reset pencarian dan fokus ke kolom cari siswa -->
    <button type="button" id="btnKembaliCari" class="hidden md:hidden fixed bottom-5 right-4 z-50 bg-primary hover:bg-primary-hover active:scale-95 text-white px-4 py-3 rounded-full shadow-lg text-xs font-semibold items-center gap-1.5 min-h-[44px] transition-transform">
        <span class="material-symbols-outlined text-base">search</span>
        <span>Masuk</span>
    </button>
</main>

<script>
    const kolomPencarian = document.getElementById('cariSiswa');
    const btnKembaliCari = document.getElementById('btnKembaliCari');

    function setTombolKembaliVisible(visible) {
        if (!btnKembaliCari) return;
        btnKembaliCari.classList.toggle('hidden', !visible);
        btnKembaliCari.classList.toggle('flex', visible);
    }

    function kembaliKePencarian() {
        if (!kolomPencarian) return;
        kolomPencarian.value = '';
        kolomPencarian.dispatchEvent(new Event('input'));
        kolomPencarian.scrollIntoView({ behavior: 'auto', block: 'center' });
        kolomPencarian.focus();
        setTombolKembaliVisible(false);
    }

    if (kolomPencarian) {
        kolomPencarian.addEventListener('input', function() {
            const q = this.value.toLowerCase().trim();
            document.querySelectorAll('tr.data-row').forEach(row => {
                const nameEl = row.querySelector('.student-name');
                const name = nameEl ? nameEl.innerText.toLowerCase() : '';
                row.style.display = name.includes(q) ? '' : 'none';
            });
            const hideOnMobile = q !== '' && window.innerWidth < 768;
            document.querySelectorAll('.mobile-hide-on-search').forEach(el => {
                el.style.display = hideOnMobile ? 'none' : '';
            });
        });
    }

    if (btnKembaliCari) {
        btnKembaliCari.addEventListener('click', kembaliKePencarian);
    }

    const targetDropdown = document.getElementById('targetKolom');
    const colsOrder = ['h_uts', 'uts', 't_uts', 'h_uas', 'uas', 't_uas'];

    // Enter returns to student search; arrow keys navigate the grid
    document.querySelectorAll('.nilai-input').forEach(input => {
        input.addEventListener('focus', () => setTombolKembaliVisible(true));
        input.addEventListener('blur', (e) => {
            if (e.relatedTarget === btnKembaliCari) return;
            setTimeout(() => {
                const active = document.activeElement;
                if (!active || (!active.classList.contains('nilai-input') && active !== btnKembaliCari)) {
                    setTombolKembaliVisible(false);
                }
            }, 180);
        });

        input.addEventListener('keydown', function(e) {
            const currentRow = parseInt(this.getAttribute('data-row'));
            const currentCol = this.getAttribute('data-col');
            const colIndex = colsOrder.indexOf(currentCol);

            if (e.key === 'Enter') {
                // Sesuai siklus asli: kembali ke kolom pencarian nama
                e.preventDefault();
                kembaliKePencarian();
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                const nextRow = document.querySelector(`.data-row[data-index="${currentRow + 1}"] .input-${currentCol}`);
                if (nextRow) {
                    nextRow.focus();
                    nextRow.select();
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                const prevRow = document.querySelector(`.data-row[data-index="${currentRow - 1}"] .input-${currentCol}`);
                if (prevRow) {
                    prevRow.focus();
                    prevRow.select();
                }
            } else if (e.key === 'ArrowRight' && this.selectionEnd === this.value.length) {
                if (colIndex < colsOrder.length - 1) {
                    const nextColInput = document.querySelector(`.data-row[data-index="${currentRow}"] .input-${colsOrder[colIndex + 1]}`);
                    if (nextColInput) {
                        e.preventDefault();
                        nextColInput.focus();
                        nextColInput.select();
                    }
                }
            } else if (e.key === 'ArrowLeft' && this.selectionStart === 0) {
                if (colIndex > 0) {
                    const prevColInput = document.querySelector(`.data-row[data-index="${currentRow}"] .input-${colsOrder[colIndex - 1]}`);
                    if (prevColInput) {
                        e.preventDefault();
                        prevColInput.focus();
                        prevColInput.select();
                    }
                }
            }
        });
    });

    // Enter in search box focuses the target column of the first matched student
    if (kolomPencarian) {
        kolomPencarian.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                const targetCol = targetDropdown.value;
                const visibleRows = Array.from(document.querySelectorAll('tr.data-row'))
                                         .filter(row => row.style.display !== 'none');
                if (visibleRows.length > 0) {
                    const targetInput = visibleRows[0].querySelector('.input-' + targetCol);
                    if (targetInput) {
                        targetInput.focus();
                        targetInput.select();
                    }
                }
            }
        });

        kolomPencarian.addEventListener('focus', function() { this.select(); });
        kolomPencarian.addEventListener('mouseup', function(e) { e.preventDefault(); }, { once: true });
    }

    // Direct clipboard paste into active target column
    const pasteBox = document.getElementById('pasteBox');
    if (pasteBox) {
        pasteBox.addEventListener('paste', (e) => {
            e.preventDefault();
            const text = (e.clipboardData || window.clipboardData).getData('text');
            const rows = text.split(/[\r\n\t]+/).filter(r => r.trim() !== "");
            
            const targetClass = targetDropdown.value;
            const barisTerlihat = Array.from(document.querySelectorAll('tr.data-row'))
                                       .filter(row => row.style.display !== 'none');

            let berhasilTerisi = 0;
            rows.forEach((value, index) => {
                if (barisTerlihat[index]) {
                    const targetInput = barisTerlihat[index].querySelector('.input-' + targetClass);
                    let cleanedValue = value.replace(/[^0-9,.]/g, ''); 
                                    
                    if (cleanedValue !== "" && targetInput) {
                        cleanedValue = cleanedValue.replace(',', '.'); 
                        cleanedValue = parseFloat(cleanedValue).toString(); 

                        targetInput.value = cleanedValue;
                        targetInput.parentElement.classList.add('bg-success-subtle');
                        setTimeout(() => targetInput.parentElement.classList.remove('bg-success-subtle'), 1200);
                        berhasilTerisi++;
                    }
                }
            });
            pasteBox.value = '';
            pasteBox.placeholder = `${berhasilTerisi} nilai terisi di ${targetDropdown.options[targetDropdown.selectedIndex].text}!`;
            setTimeout(() => pasteBox.placeholder = "Klik & Tempel (Ctrl+V) deret nilai...", 3000);
        });
    }

    // Match and reorder student rows based on external roster
    const STORAGE_KEY = 'memori_input_eduscore';

    document.addEventListener('DOMContentLoaded', () => {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('status') === 'saved') {
            const totalSaved = parseInt(urlParams.get('total') || '0', 10);
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: totalSaved > 0 ? `Data nilai ${totalSaved} siswa tersimpan` : 'Data nilai tersimpan',
                showConfirmButton: false,
                timer: 2500,
                timerProgressBar: true
            });
            urlParams.delete('status');
            urlParams.delete('total');
            const cleanQuery = urlParams.toString();
            window.history.replaceState({}, document.title, window.location.pathname + (cleanQuery ? '?' + cleanQuery : ''));
        }

        if (kolomPencarian) {
            kolomPencarian.focus();
            kolomPencarian.select();
        }

        const memori = localStorage.getItem(STORAGE_KEY) || sessionStorage.getItem(STORAGE_KEY);
        if (memori) {
            const excelEl = document.getElementById('excelNames');
            if (excelEl) excelEl.value = memori;
            const syncEl = document.getElementById('syncArea');
            if (syncEl) syncEl.classList.remove('hidden');
            sesuaikanUrutan(true);
        }
    });

    function escapeHtml(str) {
        return str.replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
    }

    function isiSeratusSemua() {
        if (!targetDropdown) return;
        const targetCol = targetDropdown.value;
        const targetLabel = targetDropdown.options[targetDropdown.selectedIndex].text;
        const rows = Array.from(document.querySelectorAll('tr.data-row'));
        if (rows.length === 0) return;

        let filledCount = 0;
        const skippedNames = [];

        rows.forEach(row => {
            const input = row.querySelector('.input-' + targetCol);
            if (!input) return;
            const studentName = (row.querySelector('.student-name')?.textContent || '').trim();

            if (input.value.trim() === '') {
                input.value = '100';
                input.parentElement.classList.add('bg-success-subtle');
                setTimeout(() => input.parentElement.classList.remove('bg-success-subtle'), 1200);
                filledCount++;
            } else {
                skippedNames.push(studentName || 'Siswa tanpa nama');
            }
        });

        if (skippedNames.length === 0) {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: `${filledCount} siswa diisi 100 (${targetLabel}). Klik Simpan untuk menyimpan.`,
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true
            });
            return;
        }

        const listHtml = skippedNames
            .map(name => `<li>${escapeHtml(name)}</li>`)
            .join('');
        const summaryText = filledCount > 0
            ? `<p class="text-xs text-slate-700 mb-2"><b>${filledCount} siswa</b> kosong telah diisi <b>100</b> pada kolom <b>${escapeHtml(targetLabel)}</b>.</p>`
            : `<p class="text-xs text-slate-700 mb-2">Tidak ada sel yang diisi pada kolom <b>${escapeHtml(targetLabel)}</b>.</p>`;

        Swal.fire({
            icon: 'info',
            title: filledCount > 0 ? 'Sebagian Diisi 100' : 'Semua Sudah Ada Data',
            html: `${summaryText}
                   <p class="text-xs text-slate-600 text-left mb-1"><b>${skippedNames.length} siswa sudah ada datanya</b> sehingga tidak diisi 100:</p>
                   <ul class="text-xs text-slate-700 text-left list-disc pl-5 max-h-44 overflow-y-auto space-y-0.5 border border-slate-200 rounded-lg p-2.5 bg-slate-50">${listHtml}</ul>
                   ${filledCount > 0 ? '<p class="text-[11px] text-slate-500 mt-2">Jangan lupa klik <b>Simpan Semua Nilai</b>.</p>' : ''}`,
            confirmButtonColor: '#0f2942',
            confirmButtonText: 'OK',
            customClass: {
                popup: 'rounded-xl shadow-md border border-slate-200 text-sm font-sans',
                confirmButton: 'rounded-lg text-xs font-semibold px-4 py-2.5'
            }
        });
    }

    function hapusMemori() {
        localStorage.removeItem(STORAGE_KEY);
        sessionStorage.removeItem(STORAGE_KEY);
        const excelEl = document.getElementById('excelNames');
        if (excelEl) excelEl.value = '';
        alert("Urutan disetel ulang ke urutan abjad default.");
        location.reload();
    }

    function sesuaikanUrutan(isAuto = false) {
        const excelEl = document.getElementById('excelNames');
        if (!excelEl) return;
        const teks = excelEl.value;
        if (!teks.trim()) {
            if (!isAuto) alert("Kotak teks masih kosong!");
            return;
        }

        localStorage.setItem(STORAGE_KEY, teks);

        const excelArray = teks.split(/[\r\n\t]+/).map(n => n.trim().toLowerCase()).filter(n => n);
        const tbody = document.getElementById('tabelNilai');
        const rows = Array.from(tbody.querySelectorAll('tr.data-row'));
        
        let barisCocok = [];
        let barisSisa = [...rows];
        let namaTidakDitemukan = [];

        excelArray.forEach(namaExcel => {
            const index = barisSisa.findIndex(r => r.getAttribute('data-nama') === namaExcel);
            if (index > -1) barisCocok.push(barisSisa.splice(index, 1)[0]);
            else namaTidakDitemukan.push(namaExcel);
        });

        tbody.innerHTML = '';
        
        barisCocok.forEach(row => tbody.appendChild(row));
        barisSisa.forEach(row => {
            row.classList.add('opacity-50', 'bg-slate-100');
            tbody.appendChild(row);
        });

        const warningBox = document.getElementById('warningBox');
        if (warningBox) {
            if (namaTidakDitemukan.length > 0) {
                warningBox.classList.remove('hidden');
                warningBox.innerHTML = `<b>Peringatan:</b> ${namaTidakDitemukan.length} nama dari Excel tidak cocok dengan data sistem. Baris selebihnya ditempatkan di bawah.`;
            } else {
                warningBox.classList.add('hidden');
            }
        }
    }

    // Responsiveness: display only the target column on mobile
    function sesuaikanKolomMobile() {
        const isMobile = window.innerWidth < 768;
        const targetClass = targetDropdown ? targetDropdown.value : 'uts';
        const semuaKolom = document.querySelectorAll('.kolom-dinamis');

        semuaKolom.forEach(kolom => {
            if (isMobile) {
                if (kolom.classList.contains('kolom-' + targetClass)) {
                    kolom.style.display = '';
                } else {
                    kolom.style.display = 'none';
                }
            } else {
                kolom.style.display = ''; 
            }
        });
    }

    if (targetDropdown) targetDropdown.addEventListener('change', sesuaikanKolomMobile);
    document.addEventListener('DOMContentLoaded', sesuaikanKolomMobile);
    window.addEventListener('resize', sesuaikanKolomMobile);
</script>

<?php require_once '../components/footer.php'; ?>