<h2>Radier des actions</h2>

<p>
    La radiation sort des actions du compte et crédite le capital correspondant sur le
    solde financier. Elle se lance depuis la fiche de l'investisseur, par le menu
    <code>⋯</code> de l'en-tête du compte, entrée <strong>Radiation</strong>.
</p>

<p>
    Le bouton n'apparaît pas sur les catégories où la radiation n'est pas permise —
    les actions waqf, notamment, ne se reprennent pas.
</p>

<ol>
    <li>Indiquez le nombre d'actions radiées et la date réelle de la sortie.</li>
    <li>Le capital est calculé et crédité sur le solde financier du compte.</li>
    <li>Le versement à l'investisseur est une seconde opération, distincte.</li>
</ol>

<p class="note">
    <strong>Radier n'est pas payer.</strong> La radiation met l'argent sur le solde ;
    il y reste jusqu'à ce qu'un <strong>Paiement</strong> le sorte.
</p>

<p>
    La carte <strong>Radiations</strong> du tableau de bord compare chaque radiation
    à ses propres versements. Elle nomme les comptes qui attendent leur argent, avec
    le reste à verser, et signale à part ce qui a été <strong>versé en trop</strong> :
    un trop-versé sur un compte ne peut plus masquer un dû sur un autre. Elle dit
    aussi ce qui est prévu d'ici la fin du mois (selon le mois prévisionnel de
    paiement), retards compris, et résume les radiations des douze derniers mois.
    Les radiations annulées n'y comptent pas.
</p>

<h2>Le rachat par le Waqf</h2>

<p>
    Depuis le 18/12/2026, <strong>toute action radiée est rachetée par le Waqf Dolel
    Xamxam</strong>. L'application le fait d'elle-même à l'enregistrement de la
    radiation, comme à la liquidation d'une succession : un achat de type
    <strong>Rachat par le Waqf</strong> s'ajoute au compte <strong>A0107-WAQF</strong>,
    pour le même nombre d'actions et le même montant. Son numéro reprend celui de la
    radiation, précédé de <code>RACH-</code> : <code>RAD-00064</code> donne
    <code>RACH-RAD-00064</code>.
</p>

<p>
    La date du rachat se choisit sur l'écran de radiation, sous
    <strong>Rachat par le Waqf Dolel Xamxam</strong>. Chaque choix affiche la date
    qu'il donne :
</p>

<ul>
    <li><strong>Après le délai de radiation</strong> : la
        radiation plus le délai réglé sur la page des dividendes (31 jours aujourd'hui),
        sans dépasser le 1<sup>er</sup> jour du mois suivant. Avec 31 jours, c'est donc
        toujours le 1<sup>er</sup> du mois qui suit la radiation : radiée le 11/11, le
        rachat est daté du 01/12. L'investisseur sortant touche le dividende de son
        mois de sortie, le Waqf celui des mois suivants : aucun mois n'est payé deux
        fois, aucun n'est perdu.</li>
    <li><strong>Le jour de la radiation</strong> : le Waqf compte les actions tout de
        suite, même si le capital n'est pas versé. Tant que la règle de sortie n'est
        pas à 0 jour, le dividende du mois de la radiation est alors payé deux fois,
        chez l'investisseur sortant et chez le Waqf.</li>
    <li><strong>Le jour du versement</strong> (choix par défaut, recommandé) : le
        rachat n'est enregistré qu'au versement qui solde le capital, et prend sa date,
        mais jamais avant la fin du délai. Le Waqf ne devient ainsi propriétaire que de
        ce qu'il a payé. Jusque-là, les actions ne touchent le dividende chez personne,
        et l'historique annonce le rachat sans le compter.</li>
</ul>

<p class="note">
    <strong>Décision du 02/01/2027 : un paiement immédiat rachète le jour même.</strong>
    Pour cela, la règle de sortie de la page des dividendes doit être à
    <strong>0 jour</strong>. L'investisseur qui sort ne touche alors pas le dividende
    de son mois de sortie : le Waqf, qui l'a payé et détient les actions à la fin du
    mois, le touche à sa place. Son compte est soldé le jour même, sans dernier
    dividende à lui verser ensuite. Tant que la règle reste à 31 jours, le rachat
    attend le 1<sup>er</sup> du mois suivant, pour que ce mois ne soit pas payé deux
    fois.
</p>

<p>
    Le choix se change ensuite sur l'écran <strong>Corriger</strong> de la radiation,
    tant que le dividende du mois du rachat n'a pas été distribué au Waqf. Un rachat
    ne peut pas non plus tomber dans un mois déjà distribué : l'écran le refuse et
    demande un autre moment.
</p>

<p>
    Le versement à l'investisseur ne change pas : son capital est toujours porté à son
    solde, puis payé. Le rachat ne touche pas le solde du Waqf. Sur l'historique des
    radiations, chaque ligne indique son rachat et sa date.
</p>

<p>
    Sur la fiche du Waqf, l'historique des achats montre chaque rachat sous le type
    <strong>Rachat par le Waqf</strong>, avec sa <strong>provenance</strong> : la
    radiation, l'investisseur sortant et son compte, en lien vers sa fiche. Le filtre
    des types propose « Rachat par le Waqf » pour ne voir qu'eux, et la recherche
    retrouve un rachat par le numéro de la radiation ou le nom de l'investisseur. Les
    exports CSV et PDF, comme l'attestation d'achat du rachat, portent la même
    provenance.
</p>

<p class="note">
    <strong>Le rachat suit la radiation.</strong> Il ne s'annule pas seul et ne change
    pas de catégorie : annuler la radiation l'annule avec elle. Si le dividende du mois
    du rachat a déjà été distribué au Waqf, la radiation ne s'annule plus non plus.
</p>

<h2>Verser le capital</h2>

<p>
    Sur l'en-tête du compte, <strong>Paiement</strong>. L'écran reconnaît qu'il s'agit
    du capital d'une radiation et l'annonce. Renseignez le mode de paiement réel —
    espèces, virement, Wave, Orange Money — il figurera sur le reçu.
</p>

<p>
    Chaque versement produit un <strong>reçu</strong> en PDF, téléchargeable depuis la
    ligne d'écriture, et une <strong>attestation</strong> consultable par un lien
    signé qui n'oblige pas le destinataire à avoir un compte.
</p>

<p class="note">
    <strong>Le dernier dividende est annoncé d'avance.</strong> Celui qui sort en
    cours de mois touche encore le dividende de ce mois, mais il n'est connu qu'une
    fois le mois distribué, donc après son départ. L'attestation de radiation le lui
    dit : « les actions radiées ouvrent encore droit au dividende de novembre 2026 ;
    il sera porté au compte après sa distribution, puis versé ». Une fois le mois
    distribué, elle indique le montant. L'investisseur ne découvre plus ce dividende
    par un appel.
</p>

<h2>Corriger ou annuler une radiation</h2>

<p>
    <strong>Corriger</strong>, sur la ligne de la radiation, ouvre la référence, le mois
    prévu pour le versement, la pièce justificative et l'observation. Le nombre
    d'actions, le prix, la date et le capital restent figés : ils ont réduit les
    dividendes des mois suivants et fondé l'attestation.
</p>

<p>
    Le même écran porte l'<strong>annulation</strong>, tant que le dividende du mois n'a
    pas été distribué <em>et</em> que rien n'a été versé. Les actions reviennent au
    compte, le capital porté au solde en repart, et la radiation reste lisible, barrée,
    avec son motif. Pour corriger un nombre ou une date, on annule puis on ressaisit.
</p>

<p class="note">
    <strong>Une radiation déjà payée ne s'annule pas.</strong> L'argent est sorti ;
    reprenez d'abord le versement. L'écran le dit, avec le montant déjà versé.
</p>

<h2>La date de radiation et le dividende</h2>

<p>
    Les actions radiées en cours de mois touchent le dividende de ce mois-là, selon la
    règle de sortie réglée sur la page des dividendes. C'est pourquoi la
    <strong>date réelle</strong> de la radiation compte : la saisir au 1er du mois
    suivant priverait l'investisseur d'un mois qui lui revient.
</p>

<h2>Retrouver l'historique</h2>

<p>
    Chaque compte porte la liste de ses radiations, avec le numéro, la date, la
    quantité et le mode de règlement. L'ensemble s'exporte depuis
    <strong>Exports</strong>, en CSV ou en PDF, sur une période choisie.
</p>

<p class="note">
    <strong>Une radiation ne s'annule pas</strong> depuis l'écran. Si elle est
    erronée, c'est une écriture d'ajustement — réservée à la direction — qui rattrape
    le solde, et la correction reste lisible à côté de l'erreur.
</p>
