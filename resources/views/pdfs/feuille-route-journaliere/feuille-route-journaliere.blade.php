<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>FEUILLE DE ROUTE JOURNALIERE DE CAISSE</title>

    <style>
        {!! $bootstrap !!}
    </style>

    <style>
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
                {{ $centre->name }}
            </div>

            <div>
                - {{ $centre->address }} - {{ $centre->town }}
            </div>

            <div>
                BP: {{ $centre->postal_code }} {{ $centre->town }} -
                Tél. {{ $centre->tel }} {{ $centre->tel2 ? '/' . $centre->tel2 : '' }}
                / Fax: {{ $centre->fax ?? '' }}
            </div>

            <div>
                Email: {{ $centre->email }}
            </div>

            <div>
                Autorisation n° {{ $centre->autorisation }}
                NIU: {{ $centre->contribuable }}
            </div>
        </div>
    </header>

    <div class="mt-1 w-100" style="border-top: 1px double rgba(0, 0, 0, 0.75); margin-bottom: 2px"></div>
    <div class="mb-1 w-100" style="border-top: 1px double rgba(0, 0, 0, 0.75);"></div>

    <h1 class="fs-3 fw-bold text-center text-uppercase">
        FEUILLE DE ROUTE JOURNALIERE DE CAISSE
    </h1>
    <p class="fst-italic text-end m-0" style="font-size: 2.5mm;">Date d'impression: {{ now()->format('d/m/Y H:i') }}</p>

    @if(isset($start) && isset($end))
        <h2 class="fw-bold text-center fs-5 text-uppercase">
            <strong>Période :</strong>
            du {{ \Carbon\Carbon::parse($start)->format('d/m/Y') }}
            au {{ \Carbon\Carbon::parse($end)->format('d/m/Y') }}
        </h2>
    @endif

    <div class="mt-2 w-100">
        @php
            $categories = collect($result)->flatMap(function ($caissier) {
                return array_keys($caissier['prestations'] ?? []);
            })->unique()->values()->toArray();

            $colTotals = [];
            $repartitionByCategory = [];
            $repartitionGlobal = [];

            foreach ($categories as $cat) {
                $colTotals[$cat] = 0;
                $repartitionByCategory[$cat] = [];
            }

            $grandTotalGlobal = 0;

            foreach ($result as $caissier) {
                foreach ($categories as $cat) {
                    $montant = (float) ($caissier['prestations'][$cat]['total_type'] ?? 0);
                    $colTotals[$cat] += $montant;

                    $modes = $caissier['prestations'][$cat]['modes'] ?? [];
                    if (is_array($modes)) {
                        foreach ($modes as $modeName => $modeAmount) {
                            $modeAmt = (float) $modeAmount;
                            if ($modeAmt > 0) {
                                $repartitionByCategory[$cat][$modeName] = ($repartitionByCategory[$cat][$modeName] ?? 0) + $modeAmt;
                                $repartitionGlobal[$modeName] = ($repartitionGlobal[$modeName] ?? 0) + $modeAmt;
                            }
                        }
                    }
                }
                $grandTotalGlobal += (float) ($caissier['total_general'] ?? 0);
            }
        @endphp

        <table class="table table-bordered table-striped text-center border-black" style="font-size: 11px">
            <thead>
            <tr class="border-dark">
                <th class="align-middle text-capitalize">CAISSIER / CAISSIERE</th>
                @foreach($categories as $cat)
                    <th class="align-middle text-capitalize">
                        {{ $cat }}
                    </th>
                @endforeach
                <th class="align-middle text-capitalize">TOTAL GENERAL</th>
            </tr>
            </thead>

            <tbody>
            @foreach($result as $caissier)
                @php
                    $userTotal = (float) ($caissier['total_general'] ?? 0);
                @endphp
                <tr>
                    <td class="text-start fw-bold text-uppercase bg-light">
                        {{ $caissier['user_name'] }}
                    </td>

                    @foreach($categories as $cat)
                        @php
                            $montant = (float) ($caissier['prestations'][$cat]['total_type'] ?? 0);
                        @endphp
                        <td class="{{ $montant > 0 ? 'fw-bold' : 'text-muted' }}">
                            {{ $montant > 0 ? \App\Helpers\FormatPrice::format($montant) : '' }}
                        </td>
                    @endforeach

                    <td class="fw-bold">
                        {{ \App\Helpers\FormatPrice::format($userTotal) }}
                    </td>
                </tr>
            @endforeach
            </tbody>

            <tfoot>
            <tr class="table-secondary border-dark fw-bold text-black">
                <td class="text-start text-uppercase">TOTAL</td>
                @foreach($categories as $cat)
                    <td>
                        {{ $colTotals[$cat] > 0 ? \App\Helpers\FormatPrice::format($colTotals[$cat]) : '' }}
                    </td>
                @endforeach
                <td class="bg-dark text-white text-center font-monospace">
                    {{ \App\Helpers\FormatPrice::format($grandTotalGlobal) }}
                </td>
            </tr>
            </tfoot>
        </table>

        {{-- REPARTITION PAR MODE DE REGLEMENT POUR CHAQUE CATEGORIE --}}
        @if(!empty($categories))
            <div class="mt-3">
                <div class="fw-bold text-uppercase mb-1" style="font-size: 2.8mm;">
                    Répartition par mode de règlement
                </div>

                <div class="row g-2">
                    @foreach($categories as $cat)
                        @php $catModes = $repartitionByCategory[$cat] ?? []; @endphp
                        <div class="col">
                            <table class="table table-bordered table-sm border-dark text-center mb-0">
                                <thead>
                                <tr class="table-secondary border-dark">
                                    <th colspan="2" class="text-capitalize">{{ $cat }}</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($catModes as $modeName => $modeTotal)
                                    <tr>
                                        <td class="text-start fw-bold">{{ $modeName }}</td>
                                        <td class="text-end">{{ \App\Helpers\FormatPrice::format($modeTotal) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="text-muted">Aucun règlement</td>
                                    </tr>
                                @endforelse
                                </tbody>
                                @if(!empty($catModes))
                                    <tfoot>
                                    <tr class="table-light fw-bold">
                                        <td class="text-start">Total {{ $cat }}</td>
                                        <td class="text-end">{{ \App\Helpers\FormatPrice::format($colTotals[$cat]) }}</td>
                                    </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    @endforeach

                    @if(!empty($repartitionGlobal))
                        <div class="col">
                            <table class="table table-bordered table-sm border-dark text-center mb-0">
                                <thead>
                                <tr class="table-secondary border-dark">
                                    <th colspan="2" class="text-uppercase">Total par mode</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($repartitionGlobal as $modeName => $modeTotal)
                                    <tr>
                                        <td class="text-start fw-bold">{{ $modeName }}</td>
                                        <td class="text-end fw-bold">{{ \App\Helpers\FormatPrice::format($modeTotal) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                                <tfoot>
                                <tr class="table-dark text-white fw-bold">
                                    <td class="text-start">Total général</td>
                                    <td class="text-end">{{ \App\Helpers\FormatPrice::format($grandTotalGlobal) }}</td>
                                </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
</body>
</html>
