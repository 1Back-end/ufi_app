@php use Carbon\Carbon; @endphp
    <!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>ETATS JOURNALIERS DE CAISSES</title>

    <style>
        {!! $bootstrap !!}
    </style>

    <style>
        @page {
            size: A4 portrait;
            margin: 10mm;
            counter-reset: page;
        }

        body, html {
            height: 100%;
            margin: 0;
            padding: 0;
            font-size: 3mm !important;
            font-family: "Times New Roman", serif;
        }

        .print-wrapper {
            position: relative;
        }

        .print-footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            height: 10mm;
            text-align: center;
        }

        .page-number:before {
            content: "Page " counter(page) " / " counter(pages);
        }

        h1 {
            font-size: 5mm !important;
        }

        table {
            page-break-inside: auto;
            width: 100%;
        }

        thead {
            display: table-header-group;
        }

        tfoot {
            display: table-footer-group;
        }

        tr {
            page-break-inside: avoid;
            page-break-after: auto;
        }

        img {
            width: auto;
            height: auto;
        }
    </style>
</head>
<body>

<div class="col-lg-12 col-sm-12 p-0 print-wrapper">

    <header class="d-flex align-items-center size" style="font-family: 'Times New Roman', serif">
        <div class="w-25">
            @if(!empty($logo) && file_exists(public_path($logo)))
                <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path($logo))) }}" alt=""
                     class="img-fluid w-50">
            @endif
        </div>

        <div class="text-center" style="line-height: 18px">
            <div class="fs-3 text-uppercase fw-bold">
                {{ $centre->name ?? '' }}
            </div>

            <div>
                - {{ $centre->address ?? '' }} - {{ $centre->town ?? '' }}
            </div>

            <div>
                BP: {{ $centre->postal_code ?? '' }} {{ $centre->town ?? '' }} -
                Tél. {{ $centre->tel ?? '' }} {{ !empty($centre->tel2) ? '/' . $centre->tel2 : '' }}
                {{ !empty($centre->fax) ? '/ Fax: ' . $centre->fax : '' }}
            </div>

            <div>
                Email: {{ $centre->email ?? '' }}
            </div>

            <div>
                Autorisation n° {{ $centre->autorisation ?? '' }}
                NIU: {{ $centre->contribuable ?? '' }}
            </div>
        </div>
    </header>

    <div class="mt-2 w-100" style="border-top: 1px double rgb(0, 0, 0, 0.75); margin-bottom: 2px"></div>
    <div class="mb-2 w-100" style="border-top: 1px double rgb(0, 0, 0, 0.75);"></div>

    <h1 class="fs-3 fw-bold text-center text-uppercase">
        SOLDE JOURNALIERS DE LA CAISSE {{ optional($caisse)->name ?? 'TOUTES LES CAISSES' }}
    </h1>

    <p class="fst-italic text-end">Date d'impression: {{ now()->format('d/m/Y H:i') }}</p>

    @if(isset($start) && isset($end))
        <h2 class="fw-bold text-center fs-5 text-uppercase">
            <strong>Période :</strong>
            du {{ Carbon::parse($start)->format('d/m/Y') }}
            au {{ Carbon::parse($end)->format('d/m/Y') }}
        </h2>
    @endif

    @php
        $totalOuverture = 0;
        $totalPause     = 0;
        $totalFermeture = 0;
        $totalSansMonnaie = 0;
        $totalActuel    = 0;
    @endphp

    <div class="mt-3 w-100">
        <table class="table table-bordered table-striped table-sm text-center" style="font-size: 12px;">
            <thead>
            <tr class="table-secondary">
                <th>Ouverture / Fermeture</th>
                <th>Gérant(e)</th>
                <th>Solde d'ouverture</th>
                <th>Solde à la pause</th>
                <th>Solde de fermeture</th>
                <th>Petite monnaie</th>
                <th>Solde actuel</th>
            </tr>
            </thead>

            <tbody>
            @forelse($result as $session)
                @php
                    $ouverture   = (float) ($session->fonds_ouverture ?? 0);
                    $pause       = (float) ($session->fonds_en_pause ?? 0);
                    $fermeture   = (float) ($session->fonds_fermeture ?? 0);
                    $sansMonnaie = (float) ($session->sold_without_small_change ?? 0);
                    $actuel      = (float) ($session->current_sold ?? 0);

                    $totalOuverture   += $ouverture;
                    $totalPause       += $pause;
                    $totalFermeture   += $fermeture;
                    $totalSansMonnaie += $sansMonnaie;
                    $totalActuel      += $actuel;
                @endphp
                <tr>
                    <td class="text-start small">
                        <div><strong>Ouv:</strong> {{ optional($session->ouverture_ts)->format('d/m/Y H:i') ?? '-' }}</div>
                        <div><strong>Ferm:</strong> {{ optional($session->fermeture_ts)->format('d/m/Y H:i') ?? '-' }}</div>
                    </td>

                    <td class="text-uppercase fw-bold align-middle">
                        {{ $session->utilisateur->nom_utilisateur ?? $session->user_id ?? '-' }}
                    </td>

                    <td class="align-middle">
                        {{ \App\Helpers\FormatPrice::format($ouverture) }}
                    </td>

                    <td class="align-middle">
                        {{ \App\Helpers\FormatPrice::format($pause) }}
                    </td>

                    <td class="align-middle fw-bold">
                        {{ \App\Helpers\FormatPrice::format($fermeture) }}
                    </td>

                    <td class="align-middle">
                        {{ \App\Helpers\FormatPrice::format($sansMonnaie) }}
                    </td>

                    <td class="align-middle fw-bold text-success">
                        {{ \App\Helpers\FormatPrice::format($actuel) }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center py-3">Aucune donnée trouvée</td>
                </tr>
            @endforelse
            </tbody>

            @if($result->isNotEmpty())
                <tfoot>
                <tr class="table-secondary fw-bold">
                    <td colspan="2" class="text-end text-uppercase">Total période :</td>
                    <td>{{ \App\Helpers\FormatPrice::format($totalOuverture) }}</td>
                    <td>{{ \App\Helpers\FormatPrice::format($totalPause) }}</td>
                    <td>{{ \App\Helpers\FormatPrice::format($totalFermeture) }}</td>
                    <td>{{ \App\Helpers\FormatPrice::format($totalSansMonnaie) }}</td>
                    <td class="text-success">{{ \App\Helpers\FormatPrice::format($totalActuel) }}</td>
                </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
</body>
</html>
