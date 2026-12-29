<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Registre de la médecine générale</title>

    <style>
        {!! $bootstrap !!}
    </style>

    <style>
        @page {
            size: A5 landscape;
            margin: 5mm;
        }

        body, html {
            margin: 0;
            padding: 0;
            font-size: 7.5pt;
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
            height: 8mm;
            text-align: center;
            font-size: 7pt;
        }

        .page-number:before {
            content: "Page " counter(page) " / " counter(pages);
        }

        h1 {
            font-size: 11pt !important;
        }

        h2 {
            font-size: 9pt !important;
        }

        table {
            page-break-inside: auto;
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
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

        th, td {
            padding: 3px 4px !important;
            word-wrap: break-word;
            overflow-wrap: break-word;
            vertical-align: middle;
        }

        .logo-img {
            max-height: 45px;
            width: auto;
            object-fit: contain;
        }
    </style>

</head>
<body>

<div class="col-lg-12 col-sm-12 p-0 print-wrapper">
    <header class="d-flex align-items-center size" style="font-family: 'Times New Roman', serif">
        <div class="w-25">
            <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path($logo))) }}" alt=""
                 class="img-fluid w-50">
        </div>

        <div class="text-center" style="line-height: 18px">
            <div class="fs-3 text-uppercase fw-bold">
                {{ $centre->name }}
            </div>

            <div class="">
                - {{ $centre->address }} - {{ $centre->town }}
            </div>

            <div class="">
                BP: {{ $centre->postal_code }} {{ $centre->town }} -
                Tél. {{ $centre->tel }} {{ $centre->tel2 ? '/' . $centre->tel2 : '' }}
                / Fax: {{ $centre->fax ?? '' }}
            </div>

            <div class="">
                Email: {{ $centre->email }}
            </div>

            <div class="">
                Autorisation n° {{ $centre->autorisation }}
                NIU: {{ $centre->contribuable }}
            </div>
        </div>
    </header>

    <div class="mt-2 w-100" style="border-top: 1px double rgb(0, 0, 0, 0.75); margin-bottom: 2px"></div>
    <div class="mb-2 w-100" style="border-top: 1px double rgb(0, 0, 0, 0.75);"></div>


    <h1 class="fs-3 fw-bold text-center text-uppercase">
        Registre de la médecine générale
    </h1>
    <div class="d-flex justify-content-between fst-italic mb-2" style="font-size: 7pt;">
        <span>
            @if(!empty($start) && !empty($end))
                Période : {{ \Carbon\Carbon::parse($start)->format('d/m/Y') }} au {{ \Carbon\Carbon::parse($end)->format('d/m/Y') }}
            @endif
        </span>
        <span>Date d'impression : {{ now()->format('d/m/Y H:i') }}</span>
    </div>


    <div class="mt-2 w-100">
        <table class="table table-bordered table-striped text-center border-black" style="font-size: 9px;">
            <thead>
            <tr>
                <th style="width: 4%; font-style: italic;">#</th>
                <th style="width: 14%; font-style: italic;">Noms et Prénoms</th>
                <th style="width: 6%; font-style: italic;">Âge</th>
                <th style="width: 9%; font-style: italic;">Statut matrimonial</th>
                <th style="width: 9%; font-style: italic;">Profession</th>
                <th style="width: 8%; font-style: italic;">Religion</th>
                <th style="width: 10%; font-style: italic;">Résidence</th>
                <th style="width: 8%; font-style: italic;">Contact</th>
                <th style="width: 6%; font-style: italic;">M/C</th>
                <th style="width: 8%; font-style: italic;">Diagnostic</th>
                <th style="width: 7%; font-style: italic;">Bilan</th>
                <th style="width: 7%; font-style: italic;">Assurance</th>
                <th style="width: 6%; font-style: italic;">AP/NP</th>
            </tr>
            </thead>
            <tbody>
            @forelse($result ?? [] as $index => $client)
                @php
                    $prestationsCount = $client->prestations_count
                        ?? (isset($client->prestations) ? $client->prestations->count() : 0);

                    $statutPatient = $prestationsCount > 1 ? 'AP' : 'NP';

                    $diagnosticsList = collect(data_get($client, 'registre_diagnostics', []))
                    ->map(fn ($item) => is_object($item) ? ($item->description ?? null) : data_get($item, 'description', $item))
                    ->map(fn ($text) => trim((string) $text))
                    ->filter(fn ($text) => $text !== '')
                    ->values();

                $bilansList = collect(data_get($client, 'registre_bilans', []))
                    ->map(fn ($item) => is_object($item) ? ($item->description ?? null) : data_get($item, 'description', $item))
                    ->map(fn ($text) => trim((string) $text))
                    ->filter(fn ($text) => $text !== '')
                    ->values();

                @endphp
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td class="text-start">{{ $client->fullname ?? ($client->nomcomplet_client ?? '/') }}</td>
                    <td>
                        @if(!empty($client->date_naiss_cli))
                            @if(($client->age ?? 0) > 0)
                                {{ (int) $client->age }} ans
                            @else
                                @php
                                    $months = (int) round((float) ($client->age_month ?? 0));
                                    if ($months > 120) {
                                        $months = 0;
                                    }
                                @endphp
                                {{ max(0, $months) }} mois
                            @endif
                        @else
                            /
                        @endif
                    </td>
                    <td>{{ $client->statusFamiliale->description_statusfam ?? '/' }}</td>
                    <td>{{ $client->profession ?: '/' }}</td>
                    <td>{{ $client->religion ?: '/' }}</td>
                    <td class="text-start">{{ $client->addresse_cli ?: '/' }}</td>
                    <td>
                        {{ $client->tel_cli ?: '/' }}
                        @if(!empty($client->tel2_cli))
                            <br><small>{{ $client->tel2_cli }}</small>
                        @endif
                    </td>
                    <td>/</td>
                    <td class="text-start" style="word-break: break-word; vertical-align: top;">
                        @if($diagnosticsList->isNotEmpty())
                            <ul class="list-unstyled mb-0">
                                @foreach($diagnosticsList as $diagDesc)
                                    <li class="{{ !$loop->last ? 'border-bottom pb-1 mb-1' : '' }}">
                                        {{ $diagDesc }}
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            /
                        @endif
                    </td>
                    <td class="text-start" style="word-break: break-word; vertical-align: top;">
                        @if($bilansList->isNotEmpty())
                            <ul class="list-unstyled mb-0">
                                @foreach($bilansList as $bilanDesc)
                                    <li class="{{ !$loop->last ? 'border-bottom pb-1 mb-1' : '' }}">
                                        {{ $bilanDesc }}
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            /
                        @endif
                    </td>
                    <td>{{ $client->nom_assure_principale_cli ?: '/' }}</td>
                    <td><strong>{{ $statutPatient }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="12" class="text-muted">Aucune donnée disponible.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>


</body>
</html>
