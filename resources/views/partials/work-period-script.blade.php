@once
<script>
    /**
     * Periode kerja: tanggal selesai otomatis = N hari kerja dari tanggal mulai, dihitung server
     * dari Kalender Kerja (weekend & hari libur dilewati). Tanggal selesai TETAP dapat diubah
     * manual untuk audit di luar N hari kerja; jumlah hari kerjanya ikut ditampilkan.
     * Dipakai form SPT, Annual Audit & Audit Engagement.
     * config: { url, countUrl, days, start, end, error, syncTextarea? }
     */
    window.workPeriod = function (config) {
        // Tanggal pada isi SPT ditulis panjang: "09 Oktober 2026"
        const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        const toDisplay = (iso) => {
            if (!iso) return '..................';
            const [year, month, day] = iso.split('-');
            return day + ' ' + MONTHS[Number(month) - 1] + ' ' + year;
        };
        const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

        return {
            start: config.start,
            end: config.end,
            standardEnd: null,   // hasil otomatis N hari kerja
            manual: false,       // tanggal selesai diubah pengguna
            manualInfo: null,
            error: config.error,
            info: null,
            loading: false,
            seq: 0,

            async init() {
                if (!this.start) return;
                const submittedEnd = config.end;
                await this.recalculate();

                // Nilai lama (mis. setelah gagal validasi) berbeda dari hasil otomatis → pertahankan sebagai manual
                if (submittedEnd && this.standardEnd && submittedEnd !== this.standardEnd) {
                    this.end = submittedEnd;
                    await this.endChanged();
                }
            },

            /** Tanggal mulai berubah → hitung ulang N hari kerja (mengganti tanggal selesai). */
            async recalculate() {
                const seq = ++this.seq;
                this.manual = false;
                this.manualInfo = null;

                if (!this.start) {
                    this.end = '';
                    this.standardEnd = null;
                    this.info = null;
                    this.error = null;
                    return;
                }

                this.loading = true;

                try {
                    const params = new URLSearchParams({ start: this.start, days: config.days });
                    const res = await fetch(config.url + '?' + params, { headers });
                    const data = await res.json().catch(() => ({}));
                    if (seq !== this.seq) return; // abaikan respons lama

                    if (!res.ok) {
                        this.standardEnd = null;
                        this.info = null;
                        this.error = data.message || 'Tanggal selesai gagal dihitung. Isi tanggal selesai secara manual.';
                    } else {
                        this.end = data.end_date;
                        this.standardEnd = data.end_date;
                        this.info = data;
                        this.error = null;
                    }
                } catch (e) {
                    if (seq !== this.seq) return;
                    this.error = 'Tidak dapat terhubung ke server untuk menghitung tanggal selesai. Isi tanggal selesai secara manual.';
                } finally {
                    if (seq === this.seq) this.loading = false;
                }

                this.syncText();
            },

            /** Tanggal selesai diubah manual → hitung jumlah hari kerjanya. */
            async endChanged() {
                this.manual = !!this.end && this.end !== this.standardEnd;
                this.manualInfo = null;
                this.syncText();

                if (!this.manual || !this.start || !config.countUrl) return;
                if (this.end < this.start) {
                    this.manualInfo = { invalid: true };
                    return;
                }

                const seq = ++this.seq;
                try {
                    const params = new URLSearchParams({ start: this.start, end: this.end });
                    const res = await fetch(config.countUrl + '?' + params, { headers });
                    const data = await res.json().catch(() => ({}));
                    if (seq !== this.seq) return;
                    this.manualInfo = res.ok ? data : { message: data.message || 'Jumlah hari kerja tidak dapat dihitung.' };
                } catch (e) {
                    if (seq === this.seq) this.manualInfo = { message: 'Jumlah hari kerja tidak dapat dihitung.' };
                }
            },

            /** Kembalikan tanggal selesai ke hasil otomatis N hari kerja. */
            resetToStandard() {
                if (!this.standardEnd) return this.recalculate();
                this.end = this.standardEnd;
                this.manual = false;
                this.manualInfo = null;
                this.syncText();
            },

            // Perbarui kalimat "mulai tanggal ... sampai dengan tanggal ..." (bagian Untuk pada SPT)
            syncText() {
                if (!config.syncTextarea) return;

                const textarea = document.querySelector('textarea[name="' + config.syncTextarea + '"]');
                if (!textarea) return;

                // Mengenali format lama (09/10/2026) maupun format panjang (09 Oktober 2026)
                const date = '(\\d{2}\\/\\d{2}\\/\\d{4}|\\d{1,2} [A-Za-z]+ \\d{4}|\\.{3,})';
                const pattern = new RegExp('mulai tanggal ' + date + ' sampai dengan tanggal ' + date);
                textarea.value = textarea.value.replace(pattern,
                    'mulai tanggal ' + toDisplay(this.start) + ' sampai dengan tanggal ' + toDisplay(this.end));
            },
        };
    };
</script>
@endonce
