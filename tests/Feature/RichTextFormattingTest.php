<?php

namespace Tests\Feature;

use App\Support\ReviewText;
use App\Support\RichText;
use Tests\TestCase;

/** Format dari penggaris editor (indent paragraf) & penomoran lanjut tetap tersimpan setelah HTML dibersihkan. */
class RichTextFormattingTest extends TestCase
{
    public function test_review_citations_mark_key_data_and_escape_html(): void
    {
        $html = (string) ReviewText::cites('Nilai Rp23.667.767.356 (92,44%) tanggal 14 September 2023, SPT CITILINK/JKTDZQG/ST-20003/2025 <script>alert(1)</script>');

        foreach (['Rp23.667.767.356', '92,44%', '14 September 2023', 'CITILINK/JKTDZQG/ST-20003/2025'] as $cited) {
            $this->assertStringContainsString('title="Tunjukkan di dokumen">'.$cited.'</mark>', $html);
        }
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        // Isian rich text: tag dilepas, teksnya tetap di-escape
        $this->assertStringNotContainsString('<img', (string) ReviewText::cites(ReviewText::plain('<p>Teks &lt;img src=x onerror=alert(1)&gt;</p>')));
    }

    public function test_paragraph_indents_from_the_ruler_are_kept(): void
    {
        $html = RichText::clean('<p style="margin-left: 1.25cm; text-indent: -0.75cm; margin-right: 2cm;">Paragraf menjorok.</p>');

        $this->assertStringContainsString('margin-left:1.25cm', str_replace(' ', '', $html));
        $this->assertStringContainsString('text-indent:-0.75cm', str_replace(' ', '', $html));
        $this->assertStringContainsString('margin-right:2cm', str_replace(' ', '', $html));
    }

    public function test_continued_numbering_is_kept_but_other_classes_and_styles_are_removed(): void
    {
        $html = RichText::clean(
            '<ol><li>Satu</li><li>Dua</li></ol><p>Penjelasan.</p>'
            .'<ol class="ams-continue evil" start="3" onclick="x()"><li>Tiga</li></ol>'
            .'<p class="MsoNormal" style="position: fixed; text-indent: 1cm;">Teks</p>'
        );

        $this->assertStringContainsString('<ol class="ams-continue" start="3"><li>Tiga</li></ol>', $html);
        $this->assertStringNotContainsString('evil', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('MsoNormal', $html);
        $this->assertStringNotContainsString('position', $html);
        $this->assertStringContainsString('text-indent:1cm', str_replace(' ', '', $html));

        // Tampilan dokumen memakai nomor awal yang tersimpan
        $this->assertStringContainsString('start="3"', RichText::render($html));
    }

    public function test_report_tidy_removes_manual_fonts_and_normalises_spacing_and_indents(): void
    {
        $tidy = RichText::tidyReport(RichText::clean(
            '<p>&nbsp;</p><p style="font-family: Arial; font-size: 14pt; color: red; line-height: 2; text-align: justify;">Kami   telah&nbsp;&nbsp;melakukan '
            .'<span style="font-size: 16pt; background-color: yellow;">pemeriksaan</span> <strong>penting</strong>.<br><br>Paragraf kedua.<br></p>'
            .'<p>&nbsp;</p><p>&nbsp;</p><p style="margin-left: 37px; text-indent: 1.13cm; text-align: center;"><em>Tengah</em> <u>garis</u></p><p><br></p>',
            true,
        ));

        // Format huruf manual dibuang; tebal / miring / garis bawah & rata tengah tetap
        foreach (['font-family', 'font-size', 'color', 'background-color', 'line-height', 'justify'] as $gone) {
            $this->assertStringNotContainsString($gone, $tidy);
        }
        $this->assertStringContainsString('<strong>penting</strong>', $tidy);
        $this->assertStringContainsString('<em>Tengah</em>', $tidy);
        $this->assertStringContainsString('<u>garis</u>', $tidy);
        // Spasi beruntun / &nbsp; → satu spasi; <br><br> → paragraf baru
        $this->assertStringContainsString('<p>Kami telah melakukan pemeriksaan <strong>penting</strong>.</p><p>Paragraf kedua.</p>', $tidy);
        // Indent dibulatkan ke 0,25 cm (37px ≈ 0,98 cm → 1 cm; 1,13 cm → 1,25 cm)
        $this->assertStringContainsString('style="text-align:center;margin-left:1cm;text-indent:1.25cm;"', $tidy);
        // Paragraf kosong: tidak di awal/akhir, beruntun disisakan satu
        $this->assertStringStartsWith('<p>Kami', $tidy);
        $this->assertStringEndsWith('</p>', $tidy);
        $this->assertSame(1, substr_count($tidy, "<p>\u{00A0}</p>"));
        $this->assertStringNotContainsString('<p><br', $tidy);
    }

    public function test_report_tidy_keeps_lists_tables_and_images_in_template_form(): void
    {
        $tidy = RichText::tidyReport(RichText::clean(
            '<div><h1 style="color:blue">Judul</h1></div><p>Intro:</p><p>&nbsp;</p>'
            .'<ol class="ams-continue" start="3" style="list-style-type: lower-alpha; font-size: 9pt"><li><p>Satu</p><p>lanjut</p></li><li>&nbsp;</li></ol>'
            .'<p>&nbsp;</p><table style="width: 900px" border="1"><tr><td style="width:50%; background-color:#ff0" colspan="2">A</td></tr></table>'
            .'<p style="padding-left: 40px;"><img src="/lhp-images/a.png" alt="bukti" width="300" style="float: left; margin: 9px"></p>',
            true,
        ));

        $this->assertStringContainsString('<h2>Judul</h2>', $tidy);
        // Daftar: nomor awal & penomoran lanjut tetap, <p> di dalam butir dilepas, butir kosong dibuang
        $this->assertStringContainsString('<ol class="ams-continue" start="3" style="list-style-type:lower-alpha;"><li>Satu<br />lanjut</li></ol>', $tidy);
        // Tabel mengikuti gaya dokumen; colspan tetap; tanpa baris kosong di sekitar daftar/tabel
        $this->assertStringContainsString('<table border="1"><tr><td colspan="2">A</td></tr></table>', $tidy);
        $this->assertStringNotContainsString("\u{00A0}", $tidy);
        // Gambar tetap (tanpa style float); indent tombol lama (padding px) → margin cm
        $this->assertStringContainsString('<p style="margin-left:1cm;"><img src="/lhp-images/a.png" alt="bukti" width="300" /></p>', $tidy);
        // Teks polos: spasi & baris kosong dirapikan
        $this->assertSame("Demikian laporan ini.\n\nTerima kasih.", RichText::tidyReport("  Demikian   laporan ini. \n\n\n\nTerima kasih.  "));
        $this->assertNull(RichText::tidyReport('<p>&nbsp;</p><p><br></p>'));
    }
}
