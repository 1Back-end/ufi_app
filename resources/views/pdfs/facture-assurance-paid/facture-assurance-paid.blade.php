<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>FACTURES ASSURANCES</title>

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

@php
    $firstFacture = $factures->first();
    $logoFullPath = (!empty($logo) && file_exists(public_path($logo))) ? public_path($logo) : null;
    $totalMontantReclame = 0;
    $totalMontantRegle = 0;
    $totalMontantExclu = 0;
@endphp

<div class="col-lg-12 col-sm-12 p-0 print-wrapper">

    <header class="d-flex align-items-center size" style="font-family: 'Times New Roman', serif">
        <div class="w-25">
            @if($logoFullPath)
                <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logoFullPath)) }}"
                     alt="Logo {{ $centre->name ?? '' }}"
                     class="img-fluid w-50">
            @endif
        </div>

        <div class="text-center flex-grow-1" style="line-height: 18px">
            <div class="fs-3 text-uppercase fw-bold">
                {{ $centre->name ?? '' }}
            </div>

            <div>
                {{ $centre->address ?? '' }} - {{ $centre->town ?? '' }}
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
                - NIU: {{ $centre->contribuable ?? '' }}
            </div>
        </div>
    </header>

    <div class="mt-2 w-100" style="border-top: 1px double rgb(0, 0, 0, 0.75); margin-bottom: 2px"></div>
    <div class="mb-2 w-100" style="border-top: 1px double rgb(0, 0, 0, 0.75);"></div>

    <h3 class="fs-4 fw-bold text-center text-uppercase my-3">
        ÉTAT DES FACTURES RÉGLÉES PAR L'ASSURANCE {{ $firstFacture?->prestation?->priseCharge?->assureur?->nom ?? $assurance->nom ?? '' }}
        <br>
        <small class="fs-5 text-muted">
            Période du {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }} au {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }}
        </small>
    </h3>

    <p class="fst-italic text-end">Date d'impression : {{ now()->format('d/m/Y H:i') }}</p>

    @if(!empty($specialRegulation))
        <div class="border rounded p-2 mb-3 bg-light" style="font-size: 11px;">
            <div class="fw-bold text-uppercase mb-1">Détails du règlement</div>
            <div class="row">
                <div class="col-6">
                    <div><strong>N° Pièce :</strong> {{ $specialRegulation->number_piece ?? '-' }}</div>
                    <div><strong>Mode de règlement :</strong> {{ $specialRegulation->regulationMethod?->name ?? '-' }}</div>
                    <div>
                        <strong>Date pièce :</strong>
                        {{ $specialRegulation->date_piece ? \Carbon\Carbon::parse($specialRegulation->date_piece)->format('d/m/Y') : '-' }}
                    </div>
                    <div>
                        <strong>Date réception :</strong>
                        {{ $specialRegulation->date_reception ? \Carbon\Carbon::parse($specialRegulation->date_reception)->format('d/m/Y') : '-' }}
                    </div>
                </div>

                <div class="col-6">
                    <div><strong>Montant attendu :</strong> {{ \App\Helpers\FormatPrice::format($specialRegulation->amount_waiting ?? 0) }}</div>
                    <div><strong>Montant payé :</strong> {{ \App\Helpers\FormatPrice::format($specialRegulation->amount ?? 0) }}</div>
                    <div><strong>Autres exclus :</strong> {{ \App\Helpers\FormatPrice::format($specialRegulation->others_amount_excluded ?? 0) }}</div>
                </div>
            </div>
        </div>
    @endif

    @php
        $irRate = (!empty($specialRegulation) && $specialRegulation->apply_ir) ? (float) ($specialRegulation->ir_rate ?? 0) : 0;
        $tvaRate = (!empty($specialRegulation) && $specialRegulation->apply_tva) ? (float) ($specialRegulation->tva_rate ?? 0) : 0;

        $irAmount = $totalMontantRegle * ($irRate / 100);
        $tvaAmount = $totalMontantRegle * ($tvaRate / 100);
        $netAPayer = $totalMontantRegle - $irAmount + $tvaAmount;
    @endphp

    <div class="mt-2 w-100">
        <table class="table table-bordered table-striped" style="font-size: 11px;">
            <thead>
            <tr>
                <th>N°</th>
                <th>Date facture</th>
                <th>N° Facture</th>
                <th>Nom patient</th>
                <th>Montant réclamé</th>
                <th>Montant réglé</th>
                <th>Montant exclu</th>
            </tr>
            </thead>

            <tbody>
            @foreach($factures as $index => $facture)
                @php
                    $montantReclame = (float) ($facture->amount_pc ?? 0);
                    $montantRegle = (float) ($facture->amount_paid ?? 0);
                    $montantExclu = (float) ($facture->amount_contested ?? 0);

                    $totalMontantReclame += $montantReclame;
                    $totalMontantRegle += $montantRegle;
                    $totalMontantExclu += $montantExclu;
                @endphp
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ !empty($facture->date_fact) ? \Carbon\Carbon::parse($facture->date_fact)->format('d/m/Y') : '-' }}</td>
                    <td>{{ $facture->code ?? '' }}</td>
                    <td>{{ $facture->prestation?->client?->nomcomplet_client ?? '' }}</td>
                    <td class="text-end">{{ \App\Helpers\FormatPrice::format($montantReclame) }}</td>
                    <td class="text-end">{{ \App\Helpers\FormatPrice::format($montantRegle) }}</td>
                    <td class="text-end">{{ \App\Helpers\FormatPrice::format($montantExclu) }}</td>
                </tr>
            @endforeach

            @php
                $irRate = (!empty($specialRegulation) && $specialRegulation->apply_ir) ? (float) ($specialRegulation->ir_rate ?? 0) : 0;
                $tvaRate = (!empty($specialRegulation) && $specialRegulation->apply_tva) ? (float) ($specialRegulation->tva_rate ?? 0) : 0;

                $irAmount = $totalMontantRegle * ($irRate / 100);
                $tvaAmount = $totalMontantRegle * ($tvaRate / 100);
                $netAPayer = $totalMontantRegle - $irAmount + $tvaAmount;
            @endphp

            <tr class="fw-bold">
                <td colspan="4" class="text-end">Totaux :</td>
                <td class="text-end">{{ \App\Helpers\FormatPrice::format($totalMontantReclame) }}</td>
                <td class="text-end">{{ \App\Helpers\FormatPrice::format($totalMontantRegle) }}</td>
                <td class="text-end">{{ \App\Helpers\FormatPrice::format($totalMontantExclu) }}</td>
            </tr>

            @if(!empty($specialRegulation))
                <tr>
                    <td colspan="5" class="text-end fw-bold">
                        IR ({{ $irRate }}%) :
                    </td>
                    <td colspan="2" class="text-end">
                        {{ \App\Helpers\FormatPrice::format($irAmount) }}
                    </td>
                </tr>
                <tr>
                    <td colspan="5" class="text-end fw-bold">
                        TVA ({{ $tvaRate }}%) :
                    </td>
                    <td colspan="2" class="text-end">
                        {{ \App\Helpers\FormatPrice::format($tvaAmount) }}
                    </td>
                </tr>
                <tr class="fw-bold">
                    <td colspan="5" class="text-end">Net à payer :</td>
                    <td colspan="2" class="text-end">
                        {{ \App\Helpers\FormatPrice::format($netAPayer) }}
                    </td>
                </tr>
            @endif
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
