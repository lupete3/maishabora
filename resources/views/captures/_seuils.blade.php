{{-- Origine des signaux, commune à la page et au PDF --}}
@php use App\Support\CaptureResume; @endphp
<p class="mb-1 mt-2">
    <strong>Retards :</strong> vert sous {{ CaptureResume::PAR_MAX }} %, maximum indiqué par l'instruction 004 de la Banque Centrale du Congo (14 avril 2012).
    Rouge à partir de {{ CaptureResume::PAR_CRITIQUE }} %, un réglage de l'application.
</p>
<p class="mb-1">
    <strong>Argent en caisse :</strong> vert à partir de {{ CaptureResume::LIQUIDITE_MIN }} % des dépôts, d'après le minimum de liquidité de l'instruction 002 de la BCC.
    Le calcul est simplifié, sans les banques : il ne remplace pas le ratio officiel. Rouge sous {{ CaptureResume::LIQUIDITE_CRITIQUE }} %, un réglage de l'application.
</p>
<p class="mb-0">Le comptable doit relire ces textes avant tout envoi officiel.</p>
