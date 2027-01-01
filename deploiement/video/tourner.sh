#!/usr/bin/env bash
# --------------------------------------------------------------------------
# Tutoriel vidéo de l'espace investisseur (voir video.js pour le scénario).
#
# Filmé sur la DÉMO LOCALE (amanah_demo, données fictives), avec le dossier
# « Fatou Ndiaye » (fatou.ndiaye@example.sn). Pour montrer la première
# connexion, le compte est marqué « doit changer son mot de passe », puis
# remis tel quel à la fin, même si le tournage échoue.
#
# Prérequis :
#   - le serveur de la démo sur http://localhost:8001 (preview « amanah ») ;
#   - Microsoft Edge et la voix « Microsoft Hortense » (Windows) ;
#   - une fois : cd deploiement/video && npm install
#                && node node_modules/ffmpeg-static/install.js
#                && npx playwright-core install ffmpeg
#
# Usage :
#   MDP='mot de passe de la démo' bash deploiement/video/tourner.sh
#   MDP='…' FORMATS=ordinateur bash deploiement/video/tourner.sh   (un seul format)
#
# Sorties, servies par le mode d'emploi (page « Mon espace investisseur ») :
#   public/videos/espace-investisseur-telephone.mp4  (+ .jpg, image d'attente)
#   public/videos/espace-investisseur-ordinateur.mp4 (+ .jpg)
# À commiter : l'archive de déploiement part du dernier commit.
# --------------------------------------------------------------------------
set -euo pipefail

ici="$(cd "$(dirname "$0")" && pwd)"
racine="$(cd "$ici/../.." && pwd)"
mysql="${MYSQL:-/c/xampp/mysql/bin/mysql} -uroot amanah_demo"
compte="fatou.ndiaye@example.sn"

: "${MDP:?Indiquez le mot de passe de la démo dans MDP.}"
export MDP
export NOUVEAU="${NOUVEAU:-Fatou-Secret-2027}"

ancien_hash="$($mysql -N -e "SELECT password FROM users WHERE email = '$compte'")"
[ -n "$ancien_hash" ] || { echo "Compte $compte introuvable dans amanah_demo."; exit 1; }

remettre() {
    $mysql -e "UPDATE users SET password = '$ancien_hash', doit_changer_mot_de_passe = 0 WHERE email = '$compte'"
    echo "Compte de démo remis en état."
}
trap remettre EXIT

cd "$ici"
for format in ${FORMATS:-telephone ordinateur}; do
    # Chaque tournage repart d'un compte « première connexion ».
    $mysql -e "UPDATE users SET password = '$ancien_hash', doit_changer_mot_de_passe = 1 WHERE email = '$compte'"
    FORMAT="$format" node video.js
done
