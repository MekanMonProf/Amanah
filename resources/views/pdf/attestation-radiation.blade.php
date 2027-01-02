<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 30px 40px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1f2937; }
        .en-tete { border-bottom: 2px solid #047857; padding-bottom: 10px; margin-bottom: 24px; }
        .en-tete .nom-projet { font-size: 18px; font-weight: bold; color: #047857; }
        .en-tete .sous-titre { font-size: 11px; color: #6b7280; }
        h1 { font-size: 16px; text-align: center; margin: 20px 0 30px 0; text-transform: uppercase; letter-spacing: 1px; }
        .texte { line-height: 1.8; text-align: justify; margin-bottom: 20px; }
        table.details { width: 100%; border-collapse: collapse; margin: 20px 0; }
        table.details td { padding: 7px 10px; border: 1px solid #e5e7eb; }
        table.details td.label { background-color: #f9fafb; color: #6b7280; width: 200px; }
        .montant-total { font-size: 15px; font-weight: bold; color: #047857; }
        .statut-paye { color: #047857; font-weight: bold; }
        .statut-partiel { color: #b45309; font-weight: bold; }
        .statut-non-paye { color: #6b7280; font-weight: bold; }
        .pied-page { margin-top: 60px; padding-top: 10px; border-top: 1px solid #e5e7eb; font-size: 9px; color: #9ca3af; }
        .zone-signature { margin-top: 50px; }
        @include('pdf.partials.styles-recapitulatif')
    </style>
</head>
<body>
    <div class="en-tete">
        @include('pdf.partials.en-tete')
    </div>

    @php
        $succession = $radiation->estUneSuccession();
    @endphp

    <h1>{{ $succession ? 'Attestation de liquidation de succession' : "Attestation de radiation d'actions" }}</h1>

    @if ($succession)
        <p class="texte">
            AND DOX S.A. atteste que la succession de
            <strong>{{ $investisseur->nom_affiche }}</strong>
            (identifiant {{ $investisseur->identifiant_externe }}), déclaré décédé{{ $investisseur->date_deces ? ' le ' . $investisseur->date_deces->translatedFormat('d F Y') : '' }},
            a donné lieu à la liquidation de
            <strong>{{ number_format($radiation->nombre_actions_radiees, 0, ',', ' ') }} action(s)</strong>
            de catégorie <strong>{{ \App\Support\Libelles::categorie($compte->categorie) }}</strong>, le
            {{ $radiation->date_radiation->translatedFormat('d F Y') }}, dégageant un capital de
            {{ number_format($radiation->montant_total, 0, ',', ' ') }} CFA.
        </p>
        <p class="texte">
            Cette liquidation n'a pas été demandée par le titulaire : elle procède du
            règlement de sa succession. Le capital dégagé a été porté au compte du
            défunt, d'où il est versé à son mandataire selon la procédure en vigueur.
        </p>
    @else
        <p class="texte">
            AND DOX S.A. atteste que <strong>{{ $investisseur->nom_affiche }}</strong>
            (identifiant {{ $investisseur->identifiant_externe }}) a procédé à la radiation de
            <strong>{{ number_format($radiation->nombre_actions_radiees, 0, ',', ' ') }} action(s)</strong>
            de catégorie <strong>{{ \App\Support\Libelles::categorie($compte->categorie) }}</strong>, le
            {{ $radiation->date_radiation->translatedFormat('d F Y') }}, donnant droit à un capital de
            {{ number_format($radiation->montant_total, 0, ',', ' ') }} CFA.
        </p>
    @endif

    <table class="details">
        <tr>
            <td class="label">{{ $succession ? 'N° de liquidation' : 'N° de radiation' }}</td>
            <td>{{ $radiation->numero_radiation }}</td>
        </tr>
        <tr>
            <td class="label">Compte</td>
            <td>{{ $compte->numero_compte }} ({{ \App\Support\Libelles::categorie($compte->categorie) }})</td>
        </tr>
        <tr>
            <td class="label">{{ $succession ? 'Actions liquidées' : 'Actions radiées' }}</td>
            <td>{{ number_format($radiation->nombre_actions_radiees, 0, ',', ' ') }}</td>
        </tr>
        <tr>
            <td class="label">Prix unitaire</td>
            <td>{{ number_format($radiation->prix_unitaire_action, 0, ',', ' ') }} CFA</td>
        </tr>
        <tr>
            <td class="label">Montant total du capital</td>
            <td class="montant-total">{{ number_format($radiation->montant_total, 0, ',', ' ') }} CFA</td>
        </tr>
        <tr>
            <td class="label">{{ $succession ? 'Montant déjà versé à la succession' : 'Montant déjà versé' }}</td>
            <td>{{ number_format($montantVerse, 0, ',', ' ') }} CFA</td>
        </tr>
        <tr>
            <td class="label">Statut du versement</td>
            <td class="{{ $statutPaiement === 'Payé' ? 'statut-paye' : ($statutPaiement === 'Partiellement payé' ? 'statut-partiel' : 'statut-non-paye') }}">
                {{ $statutPaiement }}
            </td>
        </tr>
        @if ($radiation->reference_facture)
        <tr>
            <td class="label">Référence</td>
            <td>{{ $radiation->reference_facture }}</td>
        </tr>
        @endif
    </table>

    {{-- Les sorties antérieures. Un compte se vide rarement d'un coup : treize
         des quarante-six comptes radiés l'ont été en plusieurs fois, et
         l'attestation d'une sortie isolée ne disait pas où en était le
         compte. --}}
    @if ($historique->count() > 1)
        <h2 class="titre-recap">
            {{ $succession ? 'Liquidations opérées sur ce compte' : 'Radiations opérées sur ce compte' }}
        </h2>

        <table class="recap">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>N°</th>
                    <th class="chiffre">Actions</th>
                    <th class="chiffre">Prix unitaire</th>
                    <th class="chiffre">Capital</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($historique as $ligne)
                    <tr class="{{ $ligne->id === $radiation->id ? 'ligne-courante' : '' }}">
                        <td>{{ $ligne->date_radiation->format('d/m/Y') }}</td>
                        <td>{{ $ligne->numero_radiation }}</td>
                        <td class="chiffre">{{ number_format($ligne->nombre_actions_radiees, 0, ',', ' ') }}</td>
                        <td class="chiffre">{{ number_format($ligne->prix_unitaire_action, 0, ',', ' ') }}</td>
                        <td class="chiffre">{{ number_format($ligne->montant_total, 0, ',', ' ') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2">Total sorti à cette date</td>
                    <td class="chiffre">{{ number_format($actionsSorties, 0, ',', ' ') }}</td>
                    <td></td>
                    <td class="chiffre">{{ number_format($capitalSorti, 0, ',', ' ') }} CFA</td>
                </tr>
            </tfoot>
        </table>
    @endif

    {{-- Ce qui reste. C'est la question que pose quiconque sort une partie de
         ses actions, et aucun des documents ne lui répondait. On la pose même
         sur une radiation isolée, où le récapitulatif ci-dessus ne s'affiche
         pas. --}}
    <p class="texte avertissement">
        @if ($actionsRestantes > 0)
            Au {{ $radiation->date_radiation->translatedFormat('d F Y') }}, ce compte détenait encore
            <strong>{{ number_format($actionsRestantes, 0, ',', ' ') }} action(s)</strong>.
        @else
            Au {{ $radiation->date_radiation->translatedFormat('d F Y') }}, ce compte ne détenait plus
            aucune action.
        @endif
    </p>

    {{-- Le dernier dividende, dit d'avance : sans cela, l'investisseur croyait
         son compte soldé et apprenait plus tard qu'un dividende l'attendait. --}}
    @if (! empty($dernierDividende))
        <p class="texte avertissement">
            @if ($dernierDividende['montant'] === null)
                Les actions radiées ouvrent encore droit au dividende de
                <strong>{{ $dernierDividende['mois']->translatedFormat('F Y') }}</strong>, mois de la radiation.
                Ce dividende n'est pas compris dans le capital ci-dessus : il sera porté au compte
                après sa distribution{{ $actionsRestantes > 0 ? '' : ', puis versé' . ($succession ? ' à la succession' : '') }}.
            @else
                Le dividende de <strong>{{ $dernierDividende['mois']->translatedFormat('F Y') }}</strong>,
                mois de la radiation, a été porté au compte :
                <strong>{{ number_format($dernierDividende['montant'], 0, ',', ' ') }} CFA</strong>,
                en plus du capital ci-dessus.
            @endif
        </p>
    @endif

    <div class="zone-signature">
        <p>Fait à Dakar, le {{ $dateGeneration->translatedFormat('d F Y') }}.</p>
        <br><br>
        <p>Pour AND DOX S.A.</p>
    </div>

    <div class="pied-page">
        Document généré automatiquement par la plateforme AMANAH le {{ $dateGeneration->format('d/m/Y à H:i') }}.
        Le statut de versement reflète l'état au moment de la génération de ce document.
    </div>
</body>
</html>
