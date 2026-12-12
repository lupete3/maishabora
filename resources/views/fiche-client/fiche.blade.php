{{--
    Fiche client imprimable, au format du formulaire papier (A4, une seule page).
    Sert à la fiche vierge ($fiche['vierge'] = true) et à la fiche remplie ($fiche + $member).
    Données préparées par App\Services\FicheClientService.
--}}
@php
    $v = fn (string $cle) => $fiche['valeurs'][$cle] ?? null;
    $coche = function (string $groupe, string $case) use ($fiche) {
        $valeur = $fiche['cases'][$groupe] ?? null;
        $ok = is_array($valeur) ? in_array($case, $valeur, true) : $valeur === $case;
        return '<span class="case">' . ($ok ? '&#10003;' : '') . '</span>';
    };
    $autre = fn (string $groupe) => $fiche['autres'][$groupe] ?? null;
    $nomEntreprise = mb_strtoupper($company?->name ?? 'Maisha Bora');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $fiche['vierge'] ? 'Fiche client vierge' : 'Fiche client - ' . $v('nom') }}</title>
    <style>
        @page { size: A4 portrait; margin: 8mm 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9ecef; font-family: Calibri, "Segoe UI", Arial, sans-serif; font-size: 10.5px; color: #111; }
        .page { width: 190mm; min-height: 281mm; margin: 12px auto; padding: 6mm 7mm; background: #fff; box-shadow: 0 0 8px rgba(0,0,0,.15); }
        .actions { width: 190mm; margin: 12px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .actions a, .actions button { font: inherit; font-size: 13px; padding: 6px 14px; border-radius: 4px; border: 1px solid #b87710; background: #fff; color: #b87710; cursor: pointer; text-decoration: none; }
        .actions button.principal { background: #b87710; color: #fff; }

        .entete { display: flex; align-items: center; border-bottom: 2px solid #c98a2b; padding-bottom: 4px; margin-bottom: 6px; }
        .entete .logo { height: 15mm; width: 24mm; object-fit: contain; object-position: left center; }
        .entete .cote { width: 24mm; display: flex; justify-content: flex-end; }
        .entete .photo { width: 20mm; height: 24mm; border: 1px solid #333; display: flex; align-items: center; justify-content: center; overflow: hidden; font-size: 8.5px; color: #777; text-align: center; }
        .entete .photo img { width: 100%; height: 100%; object-fit: cover; }
        .entete .titre { flex: 1; text-align: center; }
        .entete h1 { margin: 0; font-size: 17px; letter-spacing: .3px; }
        .entete .date { margin-top: 2px; font-size: 11px; }

        h2 { font-size: 11px; margin: 6px 0 1px 4mm; }
        table.grille { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.grille td { border: 1px solid #333; padding: 2px 4px; height: 6.4mm; vertical-align: middle; overflow: hidden; overflow-wrap: anywhere; }
        td.lib { width: 30mm; font-weight: 600; }
        td.sous { font-weight: 600; white-space: nowrap; }
        .val { font-family: "Segoe Print", "Comic Sans MS", cursive; font-size: 11px; color: #123c8c; }
        .case { display: inline-block; width: 4mm; height: 3.6mm; border: 1px solid #333; margin: 0 6px 0 3px; vertical-align: -1px; text-align: center; line-height: 3.4mm; font-size: 10px; font-weight: 700; color: #123c8c; }
        .opt { white-space: nowrap; margin-right: 8px; }

        .ligne { display: flex; align-items: flex-end; gap: 6px; margin: 5px 0; }
        .ligne .pt { flex: 1; border-bottom: 1px dotted #333; min-height: 4.5mm; padding: 0 3px; }
        .ligne .court { flex: 0 0 32mm; }
        .bloc { margin-top: 4px; }
        .texte { margin: 3px 0; text-align: justify; line-height: 1.3; }
        .signatures { display: flex; justify-content: space-between; margin-top: 6px; }
        .signatures div { width: 45%; font-weight: 700; min-height: 15mm; }
        .nb { font-size: 9.5px; text-align: center; margin-top: 2px; font-weight: 700; }

        @media print {
            body { background: #fff; }
            .actions { display: none; }
            .page { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
<div class="actions">
    @if (! $fiche['vierge'])
        <a href="{{ route('member.details', $member->id) }}">Retour au membre</a>
    @endif
    <a href="{{ route('member.fiche-vierge') }}" target="_blank">Fiche vierge</a>
    <button class="principal" onclick="window.print()">Imprimer</button>
</div>

<div class="page">
    <div class="entete">
        <img class="logo" src="{{ asset('assets/img/logo.jpg') }}" alt="Logo">
        <div class="titre">
            <h1>FICHE CLIENT - {{ $nomEntreprise }}</h1>
            <div class="date">Date : <span class="val">{{ $v('date') ?? '........ / ........ / ................' }}</span></div>
        </div>
        <div class="cote">
            @unless ($fiche['vierge'])
                {{-- Photo du membre, ou cadre vide pour en coller une --}}
                <div class="photo">
                    @if ($v('photo'))
                        <img src="{{ $v('photo') }}" alt="Photo du membre">
                    @else
                        Photo
                    @endif
                </div>
            @endunless
        </div>
    </div>

    <h2>1. Infos de Base</h2>
    <table class="grille">
        <tr><td class="lib">Noms Complet</td><td colspan="3"><span class="val">{{ $v('nom') }}</span></td></tr>
        <tr>
            <td class="lib">Sexe</td>
            <td><span class="opt">MASCULIN {!! $coche('sexe', 'masculin') !!}</span><span class="opt">FÉMININ {!! $coche('sexe', 'feminin') !!}</span></td>
            <td class="sous" style="width:30mm">Code Système</td><td><span class="val">{{ $v('code') }}</span></td>
        </tr>
        <tr>
            <td class="lib">Date de naissance</td><td><span class="val">{{ $v('naissance') }}</span></td>
            <td class="sous">Lieu de naissance</td><td><span class="val">{{ $v('lieu_naissance') }}</span></td>
        </tr>
        <tr>
            <td class="lib">Téléphone</td><td><span class="val">{{ $v('telephone') }}</span></td>
            <td class="sous">Email</td><td><span class="val" style="font-size:9.5px">{{ $v('email') }}</span></td>
        </tr>
    </table>

    <h2>2. Identité &amp; État Civil</h2>
    <table class="grille">
        <tr>
            <td class="lib">Type de pièce</td>
            <td colspan="3">
                <span class="opt">Carte Électeur {!! $coche('piece', 'electeur') !!}</span>
                <span class="opt">Permis de conduire {!! $coche('piece', 'permis') !!}</span>
                <span class="opt">Passeport {!! $coche('piece', 'passeport') !!}</span>
                <span class="opt">Autre {!! $coche('piece', 'autre') !!}<span class="val">{{ $autre('piece') }}</span></span>
            </td>
        </tr>
        <tr><td class="lib">Numéro de pièce</td><td colspan="3"><span class="val">{{ $v('numero_piece') }}</span></td></tr>
        <tr>
            <td class="lib">État civil</td>
            <td colspan="2">
                <span class="opt">Marié(e) {!! $coche('etat_civil', 'marie') !!}</span>
                <span class="opt">Célibataire {!! $coche('etat_civil', 'celibataire') !!}</span>
                <span class="opt">Veuf(ve) {!! $coche('etat_civil', 'veuf') !!}</span>
                <span class="opt">Divorcé(e) {!! $coche('etat_civil', 'divorce') !!}</span>
            </td>
            <td><span class="sous">Nombre de dépendants</span> <span class="val">{{ $v('dependants') }}</span></td>
        </tr>
    </table>

    <h2>3. Infos Économiques et Professionnelles</h2>
    <table class="grille">
        <tr>
            <td class="lib">Profession</td>
            <td colspan="3">
                <span class="opt">Commerce {!! $coche('profession', 'commerce') !!}</span>
                <span class="opt">Agent de l'État {!! $coche('profession', 'agent_etat') !!}</span>
                <span class="opt">Étudiant {!! $coche('profession', 'etudiant') !!}</span>
                <span class="opt">Autre {!! $coche('profession', 'autre') !!}<span class="val">{{ $autre('profession') }}</span></span>
            </td>
        </tr>
        <tr>
            <td class="lib">Revenu mensuel</td><td><span class="val">{{ $v('revenu') }}</span></td>
            <td><span class="sous">Source de revenu</span> <span class="val">{{ $v('source_revenu') }}</span></td>
            <td><span class="sous">Nom de l'employeur</span> <span class="val">{{ $v('employeur') }}</span></td>
        </tr>
        <tr>
            <td class="lib">Nom du conjoint(e)</td><td colspan="2"><span class="val">{{ $v('conjoint') }}</span></td>
            <td><span class="sous">Tél. conjoint(e)</span> <span class="val">{{ $v('telephone_conjoint') }}</span></td>
        </tr>
    </table>

    <h2>4. Références</h2>
    <table class="grille">
        <tr>
            <td class="lib">Nom référence</td><td colspan="2"><span class="val">{{ $v('reference') }}</span></td>
            <td><span class="sous">Tél. référence</span> <span class="val">{{ $v('telephone_reference') }}</span></td>
        </tr>
        <tr><td class="lib">Lien avec le membre</td><td colspan="3"><span class="val">{{ $v('lien_reference') }}</span></td></tr>
    </table>

    <h2>5. Localisation</h2>
    <table class="grille">
        <tr>
            <td class="lib">Adresse physique</td><td colspan="2"><span class="val">{{ $v('adresse') }}</span></td>
            <td><span class="sous">Province</span> <span class="val">{{ $v('province') }}</span></td>
        </tr>
        <tr>
            <td class="lib">Ville</td><td><span class="val">{{ $v('ville') }}</span></td>
            <td><span class="sous">Commune</span> <span class="val">{{ $v('commune') }}</span></td>
            <td><span class="sous">Quartier</span> <span class="val">{{ $v('quartier') }}</span></td>
        </tr>
    </table>

    <h2>6. Infos Institutionnelles</h2>
    <table class="grille">
        <tr>
            <td class="lib">Date d'adhésion</td><td><span class="val">{{ $v('adhesion') }}</span></td>
            <td colspan="2">
                <span class="sous">Nationalité</span>
                <span class="opt">CONGOLAISE {!! $coche('nationalite', 'congolaise') !!}</span>
                <span class="opt">AUTRE {!! $coche('nationalite', 'autre') !!}<span class="val">{{ $autre('nationalite') }}</span></span>
            </td>
        </tr>
        <tr>
            <td class="lib">Niveau d'étude</td>
            <td colspan="3">
                <span class="opt">Primaire {!! $coche('etude', 'primaire') !!}</span>
                <span class="opt">Secondaire {!! $coche('etude', 'secondaire') !!}</span>
                <span class="opt">Université {!! $coche('etude', 'universite') !!}</span>
                <span class="opt">Autre {!! $coche('etude', 'autre') !!}<span class="val">{{ $autre('etude') }}</span></span>
            </td>
        </tr>
    </table>

    <h2>7. Type de souscription</h2>
    <table class="grille">
        <tr>
            <td class="lib">Souscription</td>
            <td><span class="sous">Épargne :</span> USD {!! $coche('souscription', 'epargne_USD') !!} CDF {!! $coche('souscription', 'epargne_CDF') !!}</td>
            <td><span class="sous">Courant :</span> USD {!! $coche('souscription', 'courant_USD') !!} CDF {!! $coche('souscription', 'courant_CDF') !!}</td>
            <td><span class="sous">Bloqué :</span> USD {!! $coche('souscription', 'bloque_USD') !!} CDF {!! $coche('souscription', 'bloque_CDF') !!}</td>
        </tr>
    </table>
    <div class="bloc">
        <div class="ligne">
            <strong>Type d'adhésion :</strong>
            <span class="opt">Personne individuelle {!! $coche('adhesion', 'individuelle') !!}</span>
            <span class="opt">ou Groupe solidaire {!! $coche('adhesion', 'groupe') !!}</span>
        </div>
        @foreach (['Nom Président', 'Nom Secrétaire', 'Nom Caissier'] as $role)
            <div class="ligne" style="margin-left:8mm">• {{ $role }} :<span class="pt"></span>Signature :<span class="pt court"></span></div>
        @endforeach
    </div>

    <h2>8. Zone à remplir par l'agent</h2>
    <div class="ligne">Agent chargé du dossier :<span class="pt"><span class="val">{{ $v('agent') }}</span></span>Signature de l'agent :<span class="pt court"></span></div>
    <div class="ligne">
        Avis de l'agent :
        <span class="opt">Favorable <span class="case"></span></span>
        <span class="opt">Non favorable <span class="case"></span></span>
        <span class="opt">Autre <span class="case"></span></span><span class="pt"></span>
    </div>

    <h2 style="margin-left:0">EN CAS DE DÉCÈS : HÉRITIER (E)</h2>
    <p class="texte">
        Advenant mon décès, j'« Ordonne » l'Association {{ $nomEntreprise }} à réduire de mon compte ses droits vis-à-vis de ma personne
        en crédit et autres frais de service. L'Association {{ $nomEntreprise }} a d'office droit de donner le solde de mes comptes au profit de :
    </p>
    <div class="ligne">Mr, Mme<span class="pt"><span class="val">{{ $v('heritier') }}</span></span>que je désigne sans aucune contrainte ni influence mon héritier (e).</div>
    <div class="ligne">N° Téléphone :<span class="pt"><span class="val">{{ $v('telephone_heritier') }}</span></span>N° Pièce d'identité :<span class="pt"></span></div>
    <div class="ligne">Nom du témoin :<span class="pt"></span>Signature :<span class="pt court"></span></div>
    <div class="ligne">Date :<span class="pt court"><span class="val">{{ $v('date') }}</span></span><span style="flex:1"></span></div>

    <div class="signatures">
        <div>Signature du membre<br><br><br>Pour Approbation</div>
        <div style="text-align:right">Président du Conseil d'Administration</div>
    </div>
    <div class="nb">NB : Toutes les mentions sont obligatoires</div>
</div>
</body>
</html>
