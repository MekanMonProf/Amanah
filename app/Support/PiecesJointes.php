<?php

namespace App\Support;

use App\Models\AchatAction;
use App\Models\PieceAchat;
use Illuminate\Support\Collection;

/**
 * Déposer les reçus d'un achat, et en garder le nom d'origine.
 *
 * Écrit à un seul endroit parce que deux écrans le font — la saisie et la
 * correction — et qu'une pièce mal enregistrée d'un côté se retrouverait
 * introuvable de l'autre.
 *
 * Le nom déposé par la personne est conservé tel quel. Le disque, lui, reçoit
 * un nom tiré au hasard : deux investisseurs envoient volontiers tous les deux
 * un « recu.pdf », et c'est au téléchargement qu'on rend le nom lisible — voir
 * DocumentController.
 */
class PiecesJointes
{
    /** Le dossier du disque privé où les reçus d'achat sont rangés. */
    public const DOSSIER = 'factures-achats';

    /**
     * @param  array<int, \Illuminate\Http\UploadedFile|null>  $fichiers
     * @return Collection<int, PieceAchat> les pièces créées
     */
    public static function attacher(AchatAction $achat, array $fichiers, ?int $userId): Collection
    {
        $creees = collect();

        foreach ($fichiers as $fichier) {
            // Livewire laisse parfois des trous dans le tableau quand une
            // sélection est remplacée : on saute sans s'en émouvoir.
            if ($fichier === null) {
                continue;
            }

            $creees->push(PieceAchat::create([
                'achat_id' => $achat->id,
                'fichier_path' => $fichier->store(self::DOSSIER, Document::DISQUE),
                'nom_fichier' => self::nomPropre($fichier->getClientOriginalName()),
                'taille' => $fichier->getSize(),
                'deposee_par' => $userId,
            ]));
        }

        return $creees;
    }

    /**
     * Le nom d'origine, débarrassé de ce qui n'a rien à faire dans un nom de
     * fichier rendu par une réponse HTTP : chemins, guillemets, retours à la
     * ligne. Il n'est jamais utilisé pour écrire sur le disque — seulement
     * pour nommer le téléchargement.
     */
    private static function nomPropre(string $nom): string
    {
        $nom = basename(str_replace('\\', '/', $nom));
        $nom = preg_replace('/[\r\n"]+/', '', $nom);

        return mb_substr(trim($nom) ?: 'piece', 0, 255);
    }
}
