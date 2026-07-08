{{--
    Layout PDF commun GESBUDEP (DomPDF).
    Sections : @section('title') pour le <title>, @yield('body') pour le contenu.
    Variables optionnelles : $footerRef (référence pied de page).
    Compatible DomPDF : pas de flexbox/grid — mise en page en tableaux, CSS inline.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>@yield('title', 'Document GESBUDEP')</title>
    <style>
        @page { margin: 40px 40px 70px 40px; }
        * { font-family: 'DejaVu Sans', sans-serif; }
        body { font-size: 10px; color: #1e293b; margin: 0; }

        /* En-tête institutionnel (dans le flux, en tête de chaque page-section) */
        .doc-header { width: 100%; border-collapse: collapse; margin-bottom: 2px; }
        .doc-header .brand-name { font-size: 13px; font-weight: bold; color: #001529; }
        .doc-header .brand-sub { font-size: 8px; color: #64748b; }
        .doc-header .brand-app { font-size: 9px; font-weight: bold; color: #15803d; }
        .doc-header .meta { font-size: 8px; }
        .doc-header .meta td { padding: 0 0 1px 0; }
        .doc-header .meta .lbl { color: #94a3b8; }
        .doc-header .meta .val { color: #0f172a; font-weight: bold; text-align: right; padding-left: 8px; }
        .header-rule { border-bottom: 2px solid #16a34a; margin: 4px 0 12px; }

        /* Pied de page fixe */
        .doc-footer { position: fixed; bottom: -50px; left: 0; right: 0; height: 40px;
            font-size: 8px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 4px; }
        .doc-footer td { color: #94a3b8; }
        .pagenum:before { content: counter(page); }
        .pagecount:before { content: counter(pages); }

        /* Titres de document */
        h1.doc-title { font-size: 20px; font-weight: bold; color: #001529; text-align: center; margin: 6px 0 2px; text-transform: uppercase; }
        .doc-subtitle { font-size: 11px; font-weight: bold; color: #15803d; text-align: center; margin: 0 0 12px; }

        /* Bloc référence (bandeau gris arrondi) */
        .ref-banner { background: #f1f5f9; border-radius: 6px; padding: 10px 14px; margin-bottom: 14px; }
        .ref-banner .ref-id { font-size: 13px; font-weight: bold; color: #001529; }
        .ref-banner .ref-sub { font-size: 9px; color: #64748b; }

        /* Cartes à sections */
        .section { border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 12px; }
        .section-title { font-size: 10px; font-weight: bold; color: #1e3a8a; text-transform: uppercase;
            padding: 7px 12px; border-bottom: 1px solid #e2e8f0; }
        .section-body { padding: 10px 12px; }

        /* Tables clé/valeur */
        table.kv { width: 100%; border-collapse: collapse; }
        table.kv td { padding: 3px 4px; vertical-align: top; font-size: 9.5px; }
        table.kv td.k { color: #64748b; width: 42%; }
        table.kv td.v { color: #0f172a; }

        /* Tables de données */
        table.data { width: 100%; border-collapse: collapse; margin: 4px 0; }
        table.data th { background: #001529; color: #fff; font-size: 8.5px; font-weight: bold;
            padding: 6px 6px; text-align: left; }
        table.data td { border-bottom: 1px solid #e2e8f0; padding: 5px 6px; font-size: 9px; }
        table.data tr:nth-child(even) td { background: #f8fafc; }
        table.data .num { text-align: right; }
        table.data tr.total td { background: #001529; color: #fff; font-weight: bold; border-bottom: none; }

        /* Financier (bandeau 5 colonnes) */
        table.fin { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.fin td { text-align: center; padding: 8px 4px; border: 1px solid #e2e8f0; }
        table.fin .fin-lbl { font-size: 8px; color: #64748b; display: block; }
        table.fin .fin-val { font-size: 11px; font-weight: bold; color: #001529; }
        table.fin td.hl .fin-val { color: #15803d; }

        /* Badges / mentions */
        .badge { display: inline-block; padding: 3px 10px; border-radius: 10px; font-size: 9px; font-weight: bold; }
        .badge-ok { background: #dcfce7; color: #15803d; }
        .badge-warn { background: #fef3c7; color: #b45309; }
        .badge-danger { background: #fee2e2; color: #b91c1c; }

        .box-green { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 10px 12px; color: #15803d; font-size: 9.5px; }
        .conform { color: #15803d; font-weight: bold; }

        .muted { color: #64748b; }
        .right { text-align: right; }
        .center { text-align: center; }
        .page-break { page-break-after: always; }
    </style>
    @stack('styles')
</head>
<body>
    <div class="doc-footer">
        <table style="width:100%; border-collapse:collapse;">
            <tr>
                <td style="width:50%;">Document officiel — GESBUDEP</td>
                <td style="width:50%; text-align:center;">Commission de la CEEAC — Version électronique vérifiable</td>
            </tr>
        </table>
    </div>

    {{-- Pagination « Page X/Y » via DomPDF (résout counter(pages), adapté à l'orientation) --}}
    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
            $size = 8;
            $text = 'Page ' . $PAGE_NUM . '/' . $PAGE_COUNT;
            $w = $pdf->get_width();
            $h = $pdf->get_height();
            $tw = $fontMetrics->getTextWidth($text, $font, $size);
            $pdf->text($w - 40 - $tw, $h - 44, $text, $font, $size, [0.58, 0.64, 0.72]);
        }
    </script>

    {{-- Filigrane diagonal (Lot 8) : mention de non-opposabilité (PROVISOIRE / COPIE / ANNULÉ …) sur chaque page. --}}
    @if (! empty($watermark ?? null))
        <script type="text/php">
            if (isset($pdf)) {
                $font = $fontMetrics->getFont('DejaVu Sans', 'bold');
                $text = '{{ $watermark }}';
                $size = 70;
                $w = $pdf->get_width();
                $h = $pdf->get_height();
                $tw = $fontMetrics->getTextWidth($text, $font, $size);
                // Centré puis incliné ~45° autour du point d'ancrage ; gris clair semi-effacé.
                $x = ($w - $tw * 0.7) / 2;
                $y = $h * 0.66;
                $pdf->page_text($x, $y, $text, $font, $size, [0.86, 0.86, 0.88], 0.0, 0.0, 45.0);
            }
        </script>
    @endif

    @yield('body')
</body>
</html>
