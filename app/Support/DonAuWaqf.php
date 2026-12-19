<?php

namespace App\Support;

use App\Models\CompteInvestissement;
use App\Models\Investisseur;

/**
 * Les dons faits au Waqf Dolel Xamxam (règle de gestion du 19/12/2026).
 *
 * Tout don au Waqf, qu'il vienne d'un compte commercial ou d'un compte waqf,
 * est reçu sur le compte waqf du Waqf, en actions waqf : ce qui entre au Waqf
 * devient inaliénable, quelle que soit sa catégorie d'origine.
 *
 * Un compte waqf ne cède rien à personne, sauf au Waqf lui-même, et seulement
 * ses actions : son solde reste immobilisé. Les dons entre investisseurs
 * gardent leur règle : même catégorie des deux côtés.
 */
class DonAuWaqf
{
    /** Le Waqf, sans le créer : une recherche ne doit rien écrire en base. */
    public static function idDuWaqf(): ?int
    {
        return Investisseur::where('nom', Investisseur::NOM_WAQF_CARITATIF)
            ->where('type_personne', 'morale')
            ->orderBy('id')
            ->value('id');
    }

    public static function estAuWaqf(CompteInvestissement $compte): bool
    {
        return (bool) $compte->investisseur?->estWaqfCaritatif();
    }

    /** Un compte dont la catégorie interdit la cession ne donne qu'au Waqf. */
    public static function versLeWaqfSeulement(CompteInvestissement $source): bool
    {
        return ! (bool) ($source->politique()?->cession_autorisee ?? true);
    }

    /**
     * Pourquoi ce don est refusé, ou null s'il est admis.
     *
     * Le destinataire est le compte choisi à l'écran ; pour le Waqf, c'est son
     * compte waqf qui reçoit, quel que soit le compte choisi.
     */
    public static function refus(CompteInvestissement $source, CompteInvestissement $destinataire, string $typeDon): ?string
    {
        if ($source->id === $destinataire->id) {
            return __("Le destinataire doit être un autre compte que le compte source.");
        }

        $sourceAuWaqf = self::estAuWaqf($source);
        $versLeWaqf = self::estAuWaqf($destinataire);

        if ($versLeWaqf && $sourceAuWaqf) {
            return __("Le Waqf ne peut pas se faire un don à lui-même.");
        }

        if (self::versLeWaqfSeulement($source)) {
            if (! $versLeWaqf) {
                return __("Un compte :categorie ne peut donner ses actions qu'au :waqf.", [
                    'categorie' => __(Libelles::categorie($source->categorie)),
                    'waqf' => Investisseur::NOM_WAQF_CARITATIF,
                ]);
            }

            if ($typeDon !== 'actions') {
                return __("Le solde d'un compte :categorie ne se donne pas : seules ses actions peuvent aller au :waqf.", [
                    'categorie' => __(Libelles::categorie($source->categorie)),
                    'waqf' => Investisseur::NOM_WAQF_CARITATIF,
                ]);
            }

            return null;
        }

        if (! $versLeWaqf && $destinataire->categorie !== $source->categorie) {
            return __("Le destinataire doit être de la même catégorie que le compte source.");
        }

        return null;
    }

    /**
     * Le compte qui reçoit vraiment le don : pour le Waqf, toujours son compte
     * waqf, ouvert au plus tard à la date du don.
     */
    public static function compteQuiRecoit(CompteInvestissement $destinataire, string $dateDon): CompteInvestissement
    {
        if (! self::estAuWaqf($destinataire)) {
            return $destinataire;
        }

        $compte = $destinataire->categorie === 'waqf'
            ? $destinataire
            : $destinataire->investisseur->compteOuCree('waqf');

        if ($compte->date_ouverture && $dateDon < $compte->date_ouverture->toDateString()) {
            $compte->update(['date_ouverture' => $dateDon]);
        }

        return $compte;
    }

    /** Le compte waqf du Waqf, créé au besoin : destination d'un compte waqf donateur. */
    public static function compteDuWaqf(): CompteInvestissement
    {
        return Investisseur::waqfCaritatif()->compteOuCree('waqf');
    }
}
