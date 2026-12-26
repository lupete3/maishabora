<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" lang="en" class="light-style layout-menu-fixed" dir="ltr"
    data-theme="theme-default" data-assets-path="{{ asset('/') }}assets/" data-template="vertical-menu-template-free">

<head>
    <meta charset="utf-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- <title>{{ config('app.name', 'Laravel') }}</title> --}}
    <title>@yield('title') - {{ config('app.name', 'Laravel') }}</title>
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('/') }}assets/img/favicon/favicon.ico" />

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <link
        href="https://fonts.googleapis.com/css2?family=Public+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700&display=swap"
        rel="stylesheet" />

    <!-- Icons. Uncomment required icon fonts -->
    <link rel="stylesheet" href="{{ asset('/') }}assets/vendor/fonts/boxicons.css" />

    @livewireStyles
    @vite(['resources/css/backend.css', 'resources/js/app.js'])

    <!-- Core CSS -->
    <link rel="stylesheet" href="{{ asset('/') }}assets/vendor/css/core.css" class="template-customizer-core-css" />

    <link rel="stylesheet" href="{{ asset('/') }}assets/vendor/css/theme-default.css"
        class="template-customizer-theme-css" />
    <link rel="stylesheet" href="{{ asset('assets/css/demo.css') }}?v={{ filemtime(public_path('assets/css/demo.css')) }}" />

    <!-- Vendors CSS -->
    <link rel="stylesheet" href="{{ asset('/') }}assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css" />

    <link rel="stylesheet" href="{{ asset('/') }}assets/vendor/libs/apex-charts/apex-charts.css" />

    <!-- Page CSS -->

    <!-- Helpers -->
    <script src="{{ asset('/') }}assets/vendor/js/helpers.js"></script>

    <!--! Template customizer & Theme config files MUST be included after core stylesheets and helpers.js in the <head> section -->
    <!--? Config:  Mandatory theme config file contain global vars & default theme options, Set your preferred theme option in this file.  -->
    <script src="{{ asset('/') }}assets/js/config.js"></script>

    <!-- ApexCharts -->
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
</head>

<body>

    <!-- Layout wrapper -->
    <div class="layout-wrapper layout-content-navbar">
        <div class="layout-container">
            <!-- Menu -->

            @include('layouts.partials.aside')

            <!-- / Menu -->

            <!-- Layout container -->
            <div class="layout-page">
                <!-- Navbar -->

                @include('layouts.partials.navbar')

                <!-- / Navbar -->

                <!-- Content wrapper -->
                <div class="content-wrapper">
                    <!-- Content -->

                    @yield('content')
                    <!-- / Content -->

                    <!-- Footer -->
                    @include('layouts.partials.footer')
                    <!-- / Footer -->

                    <div class="content-backdrop fade"></div>
                </div>
                <!-- Content wrapper -->
            </div>
            <!-- / Layout page -->
        </div>

        <!-- Overlay -->
        <div class="layout-overlay layout-menu-toggle"></div>
    </div>
    <!-- / Layout wrapper -->

    <!-- Core JS -->
    <!-- build:js assets/vendor/js/core.js -->
    <script src="{{ asset('/') }}assets/vendor/libs/jquery/jquery.js"></script>
    <script src="{{ asset('/') }}assets/vendor/libs/popper/popper.js"></script>
    <script src="{{ asset('/') }}assets/vendor/js/bootstrap.js"></script>
    <script src="{{ asset('/') }}assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js"></script>

    <script src="{{ asset('/') }}assets/vendor/js/menu.js"></script>
    <!-- endbuild -->

    {{-- ApexCharts : ne pas recharger ici assets/vendor/libs/apex-charts/apexcharts.js (3.28.3).
         Il entre en conflit avec la version de resources/js/app.js et aucun graphique ne s'affiche. --}}

    <!-- Main JS -->
    <script src="{{ asset('assets/js/main.js') }}?v={{ filemtime(public_path('assets/js/main.js')) }}"></script>

    <!-- Page JS -->
    <script src="{{ asset('/') }}assets/js/dashboards-analytics.js"></script>

    <!-- Place this tag in your head or just before your close body tag. -->
    <script async defer src="https://buttons.github.io/buttons.js"></script>

    <script>
        window.addEventListener('closeModal', event => {
            console.log('Closing modal:', event.detail.name);
            const modalId = '#' + event.detail.name;
            $(modalId).find('.select2').val(null).trigger('change');
            $(modalId).modal('hide');
        });

        window.addEventListener('openModal', event => {
            console.log('Opening modal:', event.detail.name);
            $('#' + event.detail.name).modal('show'); // Affiche la modale

        });
    </script>

    <script>
        window.addEventListener('sendConfirm', event => {
            Swal.fire({
                // icon: event.detail.type,
                title: event.detail.title,
                html: event.detail.message,
                showConfirmButton: true,
                showCancelButton: true,
                confirmButtonColor: '#33cc33',
                cancelButtonColor: '#d33',
                cancelButtonText: 'Non',
                confirmButtonText: 'Oui'

            })

                .then((result) => {

                    if (result.isConfirmed) {
                        Livewire.dispatch(event.detail.action, { id: event.detail.id });
                    } else {
                        Livewire.dispatch('makeActionCancel', { id: event.detail.id });
                    }
                });

        });

    </script>

    <script>
        function printFacture(url) {
            const showprint = window.open(url, "height=900, width=800");

            showprint.addEventListener("load", function () {
                showprint.print();

                showprint.addEventListener("afterprint", function () {
                    showprint.close();
                });
            });
        }

        /**
         * Reçu de transaction : l'agent choisit l'exemplaire à imprimer, l'original (agence) ou le
         * duplicata (client). Chaque choix est une impression séparée, que l'imprimante coupe.
         */
        function choisirExemplaireRecu(url) {
            // Fenêtre simple, sans bibliothèque : SweetAlert (Swal) n'est pas toujours chargé
            // sur le serveur (fichier compilé par Vite absent ou ancien), le bouton ne répondait plus.
            const avec = (exemplaire) => url + (url.includes('?') ? '&' : '?') + 'exemplaire=' + exemplaire;

            document.getElementById('choix-exemplaire-recu')?.remove();
            const fond = document.createElement('div');
            fond.id = 'choix-exemplaire-recu';
            fond.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:20000;display:flex;align-items:center;justify-content:center;padding:16px';
            fond.innerHTML =
                '<div style="background:#fff;border-radius:10px;max-width:380px;width:100%;padding:22px;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,.25)">' +
                '<h5 style="margin:0 0 6px">Imprimer le reçu</h5>' +
                '<p style="margin:0 0 18px;color:#666">Quel exemplaire voulez-vous imprimer ?</p>' +
                '<div style="display:flex;flex-direction:column;gap:8px">' +
                '<button type="button" data-ex="original" class="btn btn-primary">Original (agence)</button>' +
                '<button type="button" data-ex="duplicata" class="btn btn-success">Duplicata (client)</button>' +
                '<button type="button" data-ex="" class="btn btn-outline-secondary">Fermer</button>' +
                '</div></div>';

            fond.addEventListener('click', function (e) {
                const bouton = e.target.closest('button');
                if (!bouton && e.target !== fond) {
                    return;
                }
                fond.remove();
                if (bouton && bouton.dataset.ex) {
                    printFacture(avec(bouton.dataset.ex));
                }
            });
            document.body.appendChild(fond);
        }

        window.addEventListener('recu-choix-exemplaire', function (event) {
            choisirExemplaireRecu(event.detail.url);
        });

        window.addEventListener('facture-validee', function (event) {
            const url = event.detail.url;
            printFacture(url);
        });

        window.addEventListener('demander-impression', function (event) {
            Swal.fire({
                title: 'Impression du reçu',
                text: 'Voulez-vous imprimer le reçu pour cette opération ?',
                icon: 'question',
                showCancelButton: true,
                showDenyButton: true,
                confirmButtonColor: '#3085d6',
                denyButtonColor: '#10b981',
                cancelButtonColor: '#aaa',
                confirmButtonText: 'Format A4 (PC)',
                denyButtonText: 'Format Ticket (POS)',
                cancelButtonText: 'Non, Retour'
            }).then((result) => {
                if (result.isConfirmed) {
                    printFacture(event.detail.urlPC);
                    window.location.reload();
                } else if (result.isDenied) {
                    printFacture(event.detail.urlPOS);
                    window.location.reload();
                } else {
                    window.location.reload();
                }
            });
        });
    </script>

    <script>
        document.addEventListener('livewire:init', () => {

            Livewire.hook('request', ({ fail }) => {

                fail(({ status, preventDefault }) => {

                    if (status === 419) {

                        preventDefault();

                        Swal.fire({
                            icon: 'warning',
                            title: 'Session expirée',
                            text: 'Votre session a expiré. Veuillez vous reconnecter.',
                            confirmButtonText: 'Se reconnecter'
                        }).then(() => {

                            window.location.href = "{{ route('login') }}";

                        });

                    }

                });

            });

        });
    </script>

    @stack('scripts')

    @livewireScripts
</body>

</html>
