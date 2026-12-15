@php
    use App\Enums\SessionCaisseStatus;
    use App\Enums\SessionElementStatus;
    use Carbon\Carbon;
@endphp
    <!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>ETATS DE CAISSES</title>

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

    <div class="mt-2 w-100" style="border-top: 1px double rgb(0, 0, 0, 0.75); margin-bottom: 2px"></div>
    <div class="mb-2 w-100" style="border-top: 1px double rgb(0, 0, 0, 0.75);"></div>

    @php
        $caisseHeader = $caisse ?? ($result->first()->caisse ?? null);
        $caisseFilterId = $caisseHeader->id ?? null;
        $startCarbon = isset($start) ? Carbon::parse($start)->startOfDay() : Carbon::today()->startOfDay();
        $endCarbon   = isset($end) ? Carbon::parse($end)->endOfDay() : Carbon::today()->endOfDay();

        $total_encaisse_global = 0;
        $total_acomptes_global = 0;
        $reste_a_payer_global  = 0;
        $repartition_modes     = [];
        $factures_seen         = [];
        $groupedByFacture      = $result->groupBy('facture_id');

        $resolveElementStatus = function ($item): SessionElementStatus {
            if ($item->status instanceof SessionElementStatus) {
                return $item->status;
            }
            if (!empty($item->status)) {
                $parsed = SessionElementStatus::tryFrom((string) $item->status);
                if ($parsed) {
                    return $parsed;
                }
            }
            $prestationCreatedAt = optional(optional($item->facture)->prestation)->created_at;
            if ($prestationCreatedAt && !Carbon::parse($prestationCreatedAt)->isToday()) {
                return SessionElementStatus::SOLDE_FACTURE_ANTERIEURE;
            }
            return SessionElementStatus::NORMAL;
        };

        foreach ($groupedByFacture as $facture_id => $items) {
            $facture = optional($items->first())->facture;
            if (!$facture) continue;

            $montant_facture = (float) ($facture->amount_client ?? 0);

            // Tous les encaissements de la facture (toutes caisses/dates) pour le reste global de la facture
            $montant_encaisse_total_facture = (float) $facture->sessionElements()->sum('montant');
            $reste_facture = max($montant_facture - $montant_encaisse_total_facture, 0);

            // Uniquement les encaissements de CETTE caisse sur la période
            $session_elements_filtered = $facture->sessionElements()
                ->when($caisseFilterId, fn($q) => $q->where('caisse_id', $caisseFilterId))
                ->whereBetween('created_at', [$startCarbon, $endCarbon])
                ->orderBy('created_at')
                ->get();

            $montant_encaisse_facture = (float) $session_elements_filtered->sum('montant');
            $total_encaisse_global += $montant_encaisse_facture;

            if ($session_elements_filtered->isNotEmpty() && !isset($factures_seen[$facture->id])) {
                $factures_seen[$facture->id] = $montant_facture;
                $reste_a_payer_global += $reste_facture;
            }

            foreach ($session_elements_filtered as $item) {
                $modeName = optional($item->regulation_method)->name ?? 'Non spécifié';
                $repartition_modes[$modeName] = ($repartition_modes[$modeName] ?? 0) + (float) $item->montant;

                $statusEnum = $resolveElementStatus($item);
                if ($statusEnum->isAccountOrPrior()) {
                    $total_acomptes_global += (float) $item->montant;
                }
            }
        }
    @endphp

    <h1 class="fs-3 fw-bold text-center text-uppercase">
        ETAT DE LA {{ $caisseHeader->name ?? '' }}
        GÉRÉE PAR {{ $caisseHeader->user->nom_utilisateur ?? '' }}
    </h1>

    <h5 class="fs-6 fw-bold text-center text-uppercase" style="margin-top: 20px;">
        OUVERTURE :
        <span style="color: #007bff;">
            {{ $session ? \App\Helpers\FormatPrice::format($session->fonds_ouverture) : '0' }}
        </span>

        <span class="text-muted" style="margin: 0 10px;">|</span>

        PETITE MONNAIE :
        <span style="color: #007bff;">
            {{ $session ? \App\Helpers\FormatPrice::format($caisseHeader->small_change ?? 0) : '0' }}
        </span>

        <span class="text-muted" style="margin: 0 10px;">|</span>

        ACOMPTES / ANTÉRIEURS :
        <span style="color: #fd7e14;">
            {{ \App\Helpers\FormatPrice::format($session->amount_account ?? $total_acomptes_global) }}
        </span>

        <span class="text-muted" style="margin: 0 10px;">|</span>

        @if($session && $session->etat === SessionCaisseStatus::FERMEE->value)
            FERMETURE :
            <span style="color: #dc3545;">
                {{ \App\Helpers\FormatPrice::format($session->fonds_fermeture) }}
            </span>
        @else
            SOLDE ACTUEL :
            <span style="color: #28a745;">
                {{ $session ? \App\Helpers\FormatPrice::format($session->solde) : '0' }}
            </span>
        @endif
    </h5>

    <p class="fst-italic text-end">Date d'impression: {{ now()->format('d/m/Y H:i') }}</p>

    @if(isset($start) && isset($end))
        <h2 class="fw-bold text-center fs-5 text-uppercase">
            <strong>Période :</strong>
            du {{ $startCarbon->format('d/m/Y') }}
            au {{ $endCarbon->format('d/m/Y') }}
        </h2>
    @endif

    <div class="mt-2 w-100">
        <table class="table table-bordered table-striped text-center border-black" style="font-size: 11px">
            <thead>
            <tr>
                <th>N° Facture</th>
                <th>Création DT</th>
                <th>Nom patient</th>
                <th>Montant Total</th>
                <th>Nature</th>
                <th>Montant payé</th>
                <th>Reste à payé</th>
            </tr>
            </thead>

            <tbody>
            @forelse($groupedByFacture as $facture_id => $items)
                @php
                    $facture = optional($items->first())->facture;
                    if (!$facture) continue;

                    $montant_facture = (float) ($facture->amount_client ?? 0);

                    $session_elements_periode = $facture->sessionElements()
                        ->when($caisseFilterId, fn($q) => $q->where('caisse_id', $caisseFilterId))
                        ->whereBetween('created_at', [$startCarbon, $endCarbon])
                        ->orderBy('created_at')
                        ->get();

                    if ($session_elements_periode->isEmpty()) continue;

                    $montant_encaisse_total_facture = (float) $facture->sessionElements()->sum('montant');
                    $reste_facture = max($montant_facture - $montant_encaisse_total_facture, 0);

                    $statuses = $session_elements_periode->map(fn($item) => $resolveElementStatus($item));
                    $primaryStatus = $statuses->first(fn($s) => $s->isAccountOrPrior())
                        ?? $statuses->first()
                        ?? SessionElementStatus::NORMAL;
                    $isAccount = $primaryStatus->isAccountOrPrior();
                @endphp

                <tr>
                    <td>{{ $facture->code ?? '' }}</td>
                    <td>{{ optional($facture->created_at)->format('d/m/Y') ?? '' }}</td>
                    <td>{{ optional($facture->prestation->client)->nomcomplet_client ?? '' }}</td>
                    <td>{{ \App\Helpers\FormatPrice::format($montant_facture) }}</td>

                    <td>
                        <span class="fw-bold small {{ $isAccount ? 'text-warning' : 'text-primary' }}">
                            {{ $primaryStatus->label() }}
                        </span>
                    </td>

                    <td class="fw-bold text-success">
                        @foreach($session_elements_periode as $item)
                            @php
                                $paiement = (float) $item->montant;
                                $modeName = optional($item->regulation_method)->name ?? '';
                                $reference = optional($item->regulation)->reference ?? '';
                            @endphp
                            <div class="{{ !$loop->first ? 'mt-1' : '' }} small">
                                <span class="fw-bold text-success">{{ \App\Helpers\FormatPrice::format($paiement) }}</span>
                                @if($modeName !== '' || $reference !== '')
                                    <span class="text-dark fw-normal">
                                        - {{ $modeName }}
                                        @if($reference !== '')
                                            {{ $modeName !== '' ? ' - ' : '' }}Réf: {{ $reference }}
                                        @endif
                                    </span>
                                @endif
                            </div>
                        @endforeach
                    </td>
                    <td class="text-danger fw-bold">
                        {{ \App\Helpers\FormatPrice::format($reste_facture) }}
                    </td>
                </tr>

            @empty
                <tr>
                    <td colspan="7" class="text-center py-4">Aucune donnée trouvée</td>
                </tr>
            @endforelse
            </tbody>

            <tfoot>
            <tr class="table-secondary fw-bold">
                <td colspan="3" class="text-end">Total factures : {{ count($factures_seen) }}</td>
                <td class="text-warning">Acomptes : {{ \App\Helpers\FormatPrice::format($total_acomptes_global) }}</td>
                <td class="text-success" colspan="2">Encaissé : {{ \App\Helpers\FormatPrice::format($total_encaisse_global) }}</td>
                <td class="text-danger">Reste : {{ \App\Helpers\FormatPrice::format($reste_a_payer_global) }}</td>
            </tr>
            </tfoot>
        </table>

        {{-- REPARTITION --}}
        @if(count($repartition_modes) > 0)
            <div class="mt-4">
                <h6 class="fw-bold text-uppercase small text-muted mb-3 text-center">
                    Répartition par mode de règlement
                </h6>

                <div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3 justify-content-center">
                    @foreach($repartition_modes as $mode => $montant)
                        <div class="col">
                            <div class="card border-success h-100"
                                 style="border-radius: 10px; border-left: 4px solid #28a745 !important;">
                                <div class="card-body py-3 px-2 text-center">
                                    <div class="text-uppercase text-muted mb-2"
                                         style="font-size: 11px; letter-spacing: 0.5px;">
                                        {{ $mode }}
                                    </div>

                                    <div class="fw-bold text-primary fs-5">
                                        {{ \App\Helpers\FormatPrice::format($montant) }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

    </div>
</div>
</body>
</html>
