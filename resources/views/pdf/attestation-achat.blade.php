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
        $titre = match (true) {
            $achat->estUnPresent() => "Certificat d'Hommage et de Générosité",
            $achat->estUnReinvestissement() => "Attestation de réinvestissement de dividendes",
            default => "Attestation d'achat d'actions",
        };
    @endphp

    <h1>{{ $titre }}</h1>

    @if ($achat->estUnPresent())
        <p class="texte">
            AND DOX S.A. atteste que <strong>{{ $achat->offertPar->nom_affiche }}</strong>
            (identifiant {{ $achat->offertPar->identifiant_externe }}) a offert
            <strong>{{ number_format($achat->nombre_actions, 0, ',', ' ') }} action(s)</strong> Waqf,
            au prix unitaire de {{ number_format($achat->prix_unitaire, 0, ',', ' ') }} CFA par action,
            le {{ $achat->date_achat->translatedFormat('d F Y') }},
            {{-- Expression plutot qu'un @if : Blade ne reconnait pas une directive collee a un
                 mot : sa regex exige un caractere non-mot juste avant l'arobase, sinon la
                 directive est recopiee telle quelle et la vue ne compile plus. --}}
            <strong>{{ $achat->formulePresent() }} {{ $achat->present_pour }}</strong>{{ $achat->lien_avec_donateur ? ', ' . mb_strtolower($achat->lien_avec_donateur) . ' du donateur' : '' }}.
        </p>
        <p class="texte">
            Conformément au principe d'inaliénabilité du Waqf, ces actions sont versées au compte
            institutionnel <strong>{{ $investisseur->nom_affiche }}</strong> ({{ $compte->numero_compte }}).
            Elles n'ouvrent aucun droit patrimonial — ni restitution du capital, ni versement de
            dividendes — au donateur, ni à la personne honorée.
        </p>
    @elseif ($achat->estUnReinvestissement())
        <p class="texte">
            AND DOX S.A. atteste que <strong>{{ $investisseur->nom_affiche }}</strong>
            (identifiant {{ $investisseur->identifiant_externe }}) s'est vu attribuer
            <strong>{{ number_format($achat->nombre_actions, 0, ',', ' ') }} action(s)</strong>
            de catégorie <strong>{{ \App\Support\Libelles::categorie($compte->categorie) }}</strong>,
            par réinvestissement des dividendes portés à son compte,
            sur la base de {{ number_format($achat->prix_unitaire, 0, ',', ' ') }} CFA par action,
            le {{ $achat->date_achat->translatedFormat('d F Y') }}.
        </p>
        <p class="texte">
            Cette opération ne correspond à aucun versement de l'investisseur : elle convertit
            en actions les bénéfices qui lui étaient acquis, conformément à l'option de
            réinvestissement automatique retenue pour ce compte.
        </p>
    @else
        <p class="texte">
            AND DOX S.A. atteste que <strong>{{ $investisseur->nom_affiche }}</strong>
            (identifiant {{ $investisseur->identifiant_externe }}) a acquis
            <strong>{{ number_format($achat->nombre_actions, 0, ',', ' ') }} action(s)</strong>
            de catégorie <strong>{{ \App\Support\Libelles::categorie($compte->categorie) }}</strong>,
            au prix unitaire de {{ number_format($achat->prix_unitaire, 0, ',', ' ') }} CFA par action,
            le {{ $achat->date_achat->translatedFormat('d F Y') }}.
        </p>
    @endif

    <table class="details">
        @if ($achat->estUnPresent())
        <tr>
            <td class="label">{{ $achat->estEnMemoire() ? 'À la mémoire de' : 'Au profit de' }}</td>
            <td><strong>{{ $achat->present_pour }}</strong></td>
        </tr>
        @if ($achat->lien_avec_donateur)
        <tr>
            <td class="label">Lien avec le donateur</td>
            <td>{{ $achat->lien_avec_donateur }}</td>
        </tr>
        @endif
        <tr>
            <td class="label">Offert par</td>
            <td>{{ $achat->offertPar->nom_affiche }} ({{ $achat->offertPar->identifiant_externe }})</td>
        </tr>
        @endif
        <tr>
            <td class="label">{{ $achat->estUnReinvestissement() ? "N° d'opération" : "N° d'achat" }}</td>
            <td>{{ $achat->numero_achat }}</td>
        </tr>
        <tr>
            <td class="label">Compte</td>
            <td>{{ $compte->numero_compte }} ({{ \App\Support\Libelles::categorie($compte->categorie) }})</td>
        </tr>
        <tr>
            <td class="label">{{ $achat->estUnReinvestissement() ? "Nature de l'opération" : "Type d'achat" }}</td>
            <td>{{ $achat->estUnReinvestissement() ? 'Réinvestissement de dividendes' : \App\Support\Libelles::typeAchat($achat->type_achat) }}</td>
        </tr>
        {{-- Un rachat par le Waqf dit d'où viennent les actions : la radiation
             rachetée et l'investisseur sortant. --}}
        @if ($achat->provenanceEnFrancais() !== '')
            <tr>
                <td class="label">Provenance</td>
                <td>{{ $achat->provenanceEnFrancais() }}</td>
            </tr>
        @endif
        <tr>
            <td class="label">Nombre d'actions</td>
            <td>{{ number_format($achat->nombre_actions, 0, ',', ' ') }}</td>
        </tr>
        <tr>
            <td class="label">{{ $achat->estUnReinvestissement() ? "Valeur unitaire de l'action" : 'Prix unitaire' }}</td>
            <td>{{ number_format($achat->prix_unitaire, 0, ',', ' ') }} CFA</td>
        </tr>
        <tr>
            <td class="label">{{ $achat->estUnReinvestissement() ? 'Montant réinvesti' : 'Montant total' }}</td>
            <td class="montant-total">{{ number_format($achat->montant, 0, ',', ' ') }} CFA</td>
        </tr>
        @if ($achat->mode_paiement)
        <tr>
            <td class="label">Mode de paiement</td>
            <td>{{ $achat->mode_paiement }}</td>
        </tr>
        @endif
        @if ($achat->reference_facture)
        <tr>
            <td class="label">Référence</td>
            <td>{{ $achat->reference_facture }}</td>
        </tr>
        @endif
    </table>

    {{-- Les achats antérieurs. Sans objet quand celui-ci est le premier : le
         tableau ci-dessus dit déjà tout, et un récapitulatif d'une ligne ne
         ferait qu'allonger le document. --}}
    @if ($historique->count() > 1)
        <h2 class="titre-recap">
            {{ $achat->estUnPresent() ? 'Vos présents à ce jour' : 'Historique des acquisitions sur ce compte' }}
        </h2>

        <table class="recap">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>N°</th>
                    <th>Nature</th>
                    <th class="chiffre">Actions</th>
                    <th class="chiffre">Prix unitaire</th>
                    <th class="chiffre">Montant</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($historique as $ligne)
                    {{-- L'achat que cette attestation constate est signalé : le
                         lecteur doit retrouver d'un coup d'œil, dans une liste
                         qui peut en compter trente, celui dont il tient la
                         preuve entre les mains. --}}
                    <tr class="{{ $ligne->id === $achat->id ? 'ligne-courante' : '' }}">
                        <td>{{ $ligne->date_achat->format('d/m/Y') }}</td>
                        <td>{{ $ligne->numero_achat }}</td>
                        <td>
                            {{ $ligne->estUnReinvestissement()
                                ? 'Réinvestissement'
                                : \App\Support\Libelles::typeAchat($ligne->type_achat) }}
                            @if ($ligne->provenanceEnFrancais() !== '')
                                <br><span style="font-size: 85%; color: #555;">{{ $ligne->provenanceEnFrancais() }}</span>
                            @endif
                        </td>
                        <td class="chiffre">{{ number_format($ligne->nombre_actions, 0, ',', ' ') }}</td>
                        <td class="chiffre">{{ number_format($ligne->prix_unitaire, 0, ',', ' ') }}</td>
                        <td class="chiffre">{{ number_format($ligne->montant, 0, ',', ' ') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">
                        {{ $achat->estUnPresent() ? 'Total offert' : 'Total acquis à cette date' }}
                    </td>
                    <td class="chiffre">{{ number_format($actionsAcquises, 0, ',', ' ') }}</td>
                    <td></td>
                    <td class="chiffre">{{ number_format($montantCumule, 0, ',', ' ') }} CFA</td>
                </tr>
            </tfoot>
        </table>

        {{-- Versé n'est pas acquis. Sur un compte au réinvestissement
             automatique, l'essentiel des lignes vient des dividendes : le
             cumul les comprend, et sans cette précision l'investisseur lirait
             comme sien un versement qu'il n'a jamais fait. --}}
        @if ($reinvesti->isNotEmpty())
            <p class="texte avertissement">
                Sur ce total, <strong>{{ number_format($reinvesti->sum('nombre_actions'), 0, ',', ' ') }} action(s)</strong>
                proviennent du réinvestissement de dividendes, soit
                {{ number_format($reinvesti->sum('montant'), 0, ',', ' ') }} CFA
                qui ne correspondent à aucun versement : ce sont des bénéfices acquis, convertis en actions.
            </p>
        @endif

        {{-- Un mois non arrêté est un réinvestissement qui n'a pas encore eu
             lieu. Le récapitulatif reste exact, mais incomplet : le dire évite
             au porteur de chercher des actions qui n'existent pas encore. --}}
        @if ($periodesEnAttente !== [])
            @php
                $mois = collect($periodesEnAttente)
                    ->map(fn ($m) => \Illuminate\Support\Carbon::parse($m . '-01')->translatedFormat('F Y'));
            @endphp
            <p class="texte avertissement">
                @if ($mois->count() === 1)
                    Le dividende de <strong>{{ $mois->first() }}</strong> n'est pas encore arrêté.
                    Les actions issues de son réinvestissement
                @else
                    Les dividendes de <strong>{{ $mois->join(', ', ' et ') }}</strong> ne sont pas encore arrêtés.
                    Les actions issues de leur réinvestissement
                @endif
                seront inscrites à la date de leur enregistrement et figureront sur les attestations
                suivantes.
            </p>
        @endif

        {{-- Acquis n'est pas détenu. Dix pour cent des comptes ont connu une
             radiation ou un don, et pour l'un d'eux la somme des achats
             s'élève à trente actions quand il n'en détient plus aucune : une
             attestation qui tairait l'écart laisserait croire au total. --}}
        @if ($actionsDetenues !== null && $actionsDetenues !== $actionsAcquises)
            <p class="texte avertissement">
                Au {{ $achat->date_achat->translatedFormat('d F Y') }}, ce compte détenait
                <strong>{{ number_format($actionsDetenues, 0, ',', ' ') }} action(s)</strong>.
                L'écart avec le total acquis ci-dessus s'explique par les radiations ou les dons
                enregistrés sur ce compte, qui figurent sur leurs propres attestations.
            </p>
        @endif
    @endif

    <div class="zone-signature">
        <p>Fait à Dakar, le {{ $dateGeneration->translatedFormat('d F Y') }}.</p>
        <br><br>
        <p>Pour AND DOX S.A.</p>
    </div>

    <div class="pied-page">
        Document généré automatiquement par la plateforme AMANAH le {{ $dateGeneration->format('d/m/Y à H:i') }}.
    </div>
</body>
</html>
