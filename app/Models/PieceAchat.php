<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Une pièce jointe à un achat : facture, reçu Wave, bordereau de virement.
 *
 * Plusieurs par achat, parce qu'une souscription se règle souvent en plusieurs
 * envois. Le nom d'origine est gardé — c'est lui qu'on rend au téléchargement,
 * là où l'ancienne colonne unique servait le nom de stockage.
 */
class PieceAchat extends Model
{
    protected $table = 'pieces_achat';

    protected $fillable = ['achat_id', 'fichier_path', 'nom_fichier', 'taille', 'deposee_par'];

    protected $casts = ['taille' => 'integer'];

    /**
     * L'achat porteur, annulé ou non.
     *
     * La portée globale de SAnnule écarte les achats annulés partout où l'on
     * compte. Ici, elle rendrait null : un reçu doit rester consultable sur
     * une ligne annulée, que l'historique continue d'afficher, barrée.
     */
    public function achat()
    {
        return $this->belongsTo(AchatAction::class, 'achat_id')->withoutGlobalScopes();
    }

    public function deposeePar()
    {
        return $this->belongsTo(User::class, 'deposee_par');
    }

    /** « 1,4 Mo », pour annoncer le poids avant le clic. */
    public function tailleLisible(): string
    {
        if ($this->taille <= 0) {
            return '—';
        }

        return $this->taille >= 1048576
            ? __(':nombre Mo', ['nombre' => number_format($this->taille / 1048576, 1, ',', ' ')])
            : __(':nombre Ko', ['nombre' => number_format(max($this->taille / 1024, 1), 0, ',', ' ')]);
    }

    public function extension(): string
    {
        return mb_strtoupper(pathinfo($this->nom_fichier, PATHINFO_EXTENSION) ?: '?');
    }

    /**
     * Le fichier s'en va avec la ligne. Sans cela, le disque privé garderait
     * des pièces que plus rien ne désigne, et qu'aucun écran ne permettrait
     * de retrouver pour les effacer.
     */
    protected static function booted(): void
    {
        static::deleting(function (self $piece) {
            if (filled($piece->fichier_path)) {
                Storage::disk(\App\Support\Document::DISQUE)->delete($piece->fichier_path);
            }
        });
    }
}
