<?php

use App\Exports\MemberFinancialHistoryExport;
use App\Helpers\UserLogHelper;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\AgentAccountController;
use App\Http\Controllers\AgentDashboardController;
use App\Http\Controllers\TermDepositController;
use App\Http\Controllers\AgentTransactionsReportController;
use App\Http\Controllers\ClientsNonCollectes;
use App\Http\Controllers\ClientStatReportController;
use App\Http\Controllers\ClotureController;
use App\Http\Controllers\ComptabiliteController;
use App\Http\Controllers\CreateSubscriptionController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\CreditFollowUpReportController;
use App\Http\Controllers\CreditOverviewReportController;
use App\Http\Controllers\CreditReceiptController;
use App\Http\Controllers\CreditReportPdfController;
use App\Http\Controllers\DecisionDashboardController;
use App\Http\Controllers\DepositForMemberController;
use App\Http\Controllers\FundTransferController;
use App\Http\Controllers\GlobalReportController;
use App\Http\Controllers\GrantCreditController;
use App\Http\Controllers\ManageCashRegisterController;
use App\Http\Controllers\ManageContributionBookController;
use App\Http\Controllers\ManageRepaymentsController;
use App\Http\Controllers\MemberDashboardController;
use App\Http\Controllers\MemberDetailsController;
use App\Http\Controllers\MemberFinancialHistoryController;
use App\Http\Controllers\MembershipCardController;
use App\Http\Controllers\MemberTransactionReportController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\RegisterMemberByRecouvreurCOntroller;
use App\Http\Controllers\RegisterMemberController;
use App\Http\Controllers\RepaymentScheduleController;
use App\Http\Controllers\RepaymentReportController;
use App\Http\Controllers\ReportAIController;
use App\Http\Controllers\TransferToCentralCashController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WeeklyManagementReportController;
use App\Http\Controllers\CollectorIndcatorController;
use App\Http\Controllers\ObjectifController;
use App\Http\Livewire\Credit\LoanApplicationCreate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;


Route::get('/', function () {
    return redirect()->route('login');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-role|afficher-utilisateur'])->group(function () {
    Route::get('/users', [UserController::class, 'index'])->name('user.management');
    Route::get('/roles', [UserController::class, 'roles'])->name('role.management');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-informations-entreprise'])->group(function () {
    Route::get('/entreprise', [\App\Http\Controllers\Admin\CompanyInformationController::class, 'index'])->name('company.information');
    Route::post('/entreprise/update', [\App\Http\Controllers\Admin\CompanyInformationController::class, 'update'])->name('company.information.update');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-caisse-centrale'])->group(function () {
    Route::get('/caisse-centrale', [ManageCashRegisterController::class, 'index'])->name('cash.register');
    Route::get('/caisse-centrale/export-transactions', [ManageCashRegisterController::class, 'generate'])
        ->name('cash.register.export.pdf');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-client'])->group(function () {
    Route::get('/enregistrer-membre', [RegisterMemberController::class, 'index'])->name('member.register');
    Route::get('/membre/{id}', [MemberDetailsController::class, 'index'])->name('member.details');
    Route::get('/membre/{id}/export-transactions', [MemberTransactionReportController::class, 'generate'])
        ->name('member.transactions.export');
    Route::get('/receipt/transaction/{id}', [ReceiptController::class, 'generate'])->name('receipt.generate');
    Route::get('/receipt/transactionpos/{id}', [ReceiptController::class, 'generatePos'])->name('receipt.generate_pos');
});

Route::middleware(['auth', 'check.status', 'auth.session'])->group(function () {
    Route::get('/membre/{id}/export-transactions', [MemberTransactionReportController::class, 'generate'])
        ->name('member.transactions.export');
});

// Fiche client imprimable (format du formulaire papier) : remplie et vierge
Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-client'])->group(function () {
    Route::get('/membre/{id}/fiche-client', [MemberTransactionReportController::class, 'print'])
        ->name('member.print');
    Route::get('/fiche-client-vierge', [MemberTransactionReportController::class, 'blank'])
        ->name('member.fiche-vierge');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:depot-compte-membre'])->group(function () {
    Route::get('/depot-membre', [DepositForMemberController::class, 'index'])->name('deposit.member');
    Route::get('/credit/situation-pdf/{creditId}', [RepaymentScheduleController::class, 'exportSituationPdf'])
        ->name('credit.situation.pdf');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-transfert-caisse'])->group(function () {
    Route::get('/virement-caisse-centrale', [TransferToCentralCashController::class, 'index'])->name('transfer.to.central');
    Route::get('/receipt/virement/{id}', [TransferToCentralCashController::class, 'generate'])->name('transfer.receipt.generate');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-caisse-agent'])->group(function () {
    Route::get('/tableau-de-bord-agent', [AgentDashboardController::class, 'index'])->name('agent.dashboard');
});

// Module Objectifs (interface dédiée, séparée de la caisse agents)
Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-objectifs|voir-mes-objectifs'])->group(function () {
    Route::get('/objectifs', [ObjectifController::class, 'suivi'])->name('objectifs.suivi');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:gerer-objectifs'])->group(function () {
    Route::get('/objectifs/configuration', [ObjectifController::class, 'configuration'])->name('objectifs.configuration');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:gerer-comptes-agents'])->group(function () {
    Route::get('/gestion-comptes-agents', [AgentAccountController::class, 'index'])->name('agent-accounts.index');
    Route::patch('/gestion-comptes-agents/{user}/statut', [AgentAccountController::class, 'updateStatus'])
        ->name('agent-accounts.status.update');
    Route::patch('/gestion-comptes-agents/comptes/{agentAccount}/visibilite', [AgentAccountController::class, 'updateVisibility'])
        ->name('agent-accounts.visibility.update');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-depots-terme'])->group(function () {
    Route::get('/depots-a-terme', [TermDepositController::class, 'index'])->name('term-deposits.index');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:gerer-produits-depot-terme'])->group(function () {
    Route::post('/depots-a-terme/produits', [TermDepositController::class, 'storeProduct'])->name('term-deposit-products.store');
    Route::patch('/depots-a-terme/produits/{product}/statut', [TermDepositController::class, 'toggleProduct'])->name('term-deposit-products.toggle');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:ouvrir-depot-terme'])->group(function () {
    Route::get('/depots-a-terme/ouvrir', [TermDepositController::class, 'create'])->name('term-deposits.create');
    Route::post('/depots-a-terme', [TermDepositController::class, 'store'])->name('term-deposits.store');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:cloturer-depot-terme'])->group(function () {
    Route::patch('/depots-a-terme/{termDeposit}/retrait-anticipe', [TermDepositController::class, 'withdrawEarly'])
        ->name('term-deposits.withdraw-early');
    Route::patch('/depots-a-terme/{termDeposit}/regler-echeance', [TermDepositController::class, 'settleAtMaturity'])
        ->name('term-deposits.settle-maturity');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:gerer-inventaire-carnets'])
    ->prefix('inventaires-carnets')
    ->name('card-inventories.')
    ->controller(\App\Http\Controllers\MembershipCardInventoryController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nouveau', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::patch('/{inventory}/lignes/{item}', 'saveLine')->name('items.update');
        Route::post('/{inventory}/finaliser', 'finalize')->name('finalize');
        Route::get('/{inventory}/exporter', 'export')->name('export');
        Route::get('/{inventory}', 'show')->name('show');
        // Contrôle supplémentaire dans le contrôleur : permission supprimer-inventaire-carnets
        Route::delete('/{inventory}', 'destroy')->name('destroy');
    });

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-client'])->group(function () {
    Route::get('/membre/{user}/depots-a-terme/{termDeposit}', [TermDepositController::class, 'memberHistory'])
        ->name('term-deposits.member-history');
});

Route::middleware(['auth', 'check.status', 'auth.session'])->group(function () {
    Route::get('/agent/{userId}/transactions/export/{filter?}', [AgentDashboardController::class, 'exportTransactions'])
        ->name('agent.transactions.export');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:ajouter-credit'])->group(function () {
    Route::get('/octroyer-credit', [GrantCreditController::class, 'index'])->name('credit.grant');
    Route::get('/receipt/credit/{id}', [CreditReceiptController::class, 'generate'])->name('credit.receipt.generate');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-credit'])->group(function () {
    Route::get('/gestion-des-remboursements', [ManageRepaymentsController::class, 'index'])->name('repayments.manage');
    Route::get('/plan-de-remboursement/{creditId}', [RepaymentScheduleController::class, 'generate'])
        ->name('schedule.generate');
    Route::get('/rapport-global-crédits', [CreditOverviewReportController::class, 'index'])->name('report.credit.overview');
    Route::get('/export/credits-retard', [CreditReportPdfController::class, 'export'])->name('credits-retard.pdf');
    Route::get('/export/credits-retard-csv', [CreditOverviewReportController::class, 'exportCsv'])->name('credits-retard.csv');
    Route::get('/suivi-des-credits', [CreditFollowUpReportController::class, 'index'])->name('report.credit.followup');
    Route::get('/rapport-remboursements', [RepaymentReportController::class, 'index'])->name('report.repayments');
    Route::get('/comptes-membres', [MemberDetailsController::class, 'comptes'])->name('member.accounts');

});

// Sauvegarde de la base (SUPER IT).
// Le mot de passe est redemandé à l'ouverture de la PAGE (password.confirm) et non sur le lien de
// téléchargement : la page de confirmation redirige en navigation Livewire, qui ne sait pas recevoir
// un fichier (le navigateur se figeait). Le téléchargement vérifie une confirmation de moins de 15 min.
Route::middleware(['auth', 'check.status', 'auth.session', 'permission:exporter-base-donnees'])->group(function () {
    Route::get('/sauvegarde-base', [\App\Http\Controllers\DatabaseBackupController::class, 'index'])
        ->middleware('password.confirm')
        ->name('sauvegarde.index');
    Route::get('/sauvegarde-base/telecharger', [\App\Http\Controllers\DatabaseBackupController::class, 'download'])
        ->name('sauvegarde.download');
    // Sauvegardes automatiques conservées sur le serveur
    Route::get('/sauvegarde-base/fichier/{nom}', [\App\Http\Controllers\DatabaseBackupController::class, 'downloadFile'])
        ->where('nom', '[A-Za-z0-9_.\-]+')
        ->name('sauvegarde.fichier');
    Route::post('/sauvegarde-base/creer', [\App\Http\Controllers\DatabaseBackupController::class, 'createNow'])
        ->name('sauvegarde.creer');
});

// Captures : photo datée des crédits, comptes, caisses et chiffres clés
// Trois permissions : voir les chiffres, prendre une capture, saisir l'argent compté
Route::middleware(['auth', 'check.status', 'auth.session', 'permission:voir-captures|capturer-situation|saisir-argent-compte'])->prefix('captures')->name('captures.')->group(function () {
    Route::get('/', [\App\Http\Controllers\CaptureController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\CaptureController::class, 'store'])->name('store')->middleware('permission:capturer-situation');
    Route::get('/{capture}', [\App\Http\Controllers\CaptureController::class, 'show'])->name('show')->middleware('permission:voir-captures');
    Route::get('/{capture}/pdf', [\App\Http\Controllers\CaptureController::class, 'pdf'])->name('pdf')->middleware('permission:voir-captures');
    Route::get('/{capture}/saisie', [\App\Http\Controllers\CaptureController::class, 'saisie'])->name('saisie')->middleware('permission:saisir-argent-compte');
    Route::post('/{capture}/releves', [\App\Http\Controllers\CaptureController::class, 'storeReleve'])->name('releves.store')->middleware('permission:saisir-argent-compte');
    Route::post('/{capture}/releves/{releve}/annuler', [\App\Http\Controllers\CaptureController::class, 'cancelReleve'])->name('releves.cancel')->middleware('permission:saisir-argent-compte');
});

// Clôture des mois et totaux par jour
Route::middleware(['auth', 'check.status', 'auth.session', 'permission:voir-captures|cloturer-periode|rouvrir-periode'])->prefix('clotures-mensuelles')->name('clotures-mois.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ClotureMoisController::class, 'index'])->name('index');
    Route::get('/{annee}/{mois}', [\App\Http\Controllers\ClotureMoisController::class, 'show'])->whereNumber(['annee', 'mois'])->name('show');
    Route::post('/{annee}/{mois}/clore', [\App\Http\Controllers\ClotureMoisController::class, 'clore'])->whereNumber(['annee', 'mois'])->name('clore')->middleware('permission:cloturer-periode');
    Route::post('/{annee}/{mois}/rouvrir', [\App\Http\Controllers\ClotureMoisController::class, 'rouvrir'])->whereNumber(['annee', 'mois'])->name('rouvrir')->middleware('permission:rouvrir-periode');
});

// Classement des titulaires : client réel, compte interne ou de test (rapport /comptes-membres)
Route::middleware(['auth', 'check.status', 'auth.session', 'permission:classer-titulaires-comptes'])->group(function () {
    Route::get('/comptes-membres/classement', [MemberDetailsController::class, 'classementTitulaires'])->name('member.accounts.classement');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-simulation-credit'])->group(function () {
    Route::get('/smulation-credit', [RepaymentScheduleController::class, 'simulation'])->name('repayments.simulation');
});

Route::middleware(['auth', 'check.status', 'auth.session'])->group(function () {
    Route::get('/credit/applications', [CreditController::class, 'index'])->name('credit.applications.list');
    Route::get('/credit/applications/create', [CreditController::class, 'create'])->name('credit.applications.create');
    Route::get('/credit/applications/print-blank', [App\Http\Controllers\CreditPrintController::class, 'printBlank'])->name('credit.applications.print-blank');
    Route::get('/credit/applications/{id}/print-filled', [App\Http\Controllers\CreditPrintController::class, 'printFilled'])->name('credit.applications.print-filled');
    Route::get('/credit/applications/{id}', function ($id) {
        $loan = \App\Models\LoanApplication::with([
            'user',
            'business',
            'ratios',
            'cashflow',
            'balance',
            'securities',
            'fieldVisit',
            'businessProfile',
            'balanceSheetDetail',
            'cashflowAnalysis',
            'agentProposal',
        ])->findOrFail($id);
        return view('credit.applications.show', compact('loan'));
    })->name('credit.applications.show');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-carnet'])->group(function () {
    Route::get('/membres/vendre-carnet', [MembershipCardController::class, 'index'])->name('members.sell-card');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:depot-compte-membre'])->group(function () {
    Route::get('/membres/depot-carnet', [MembershipCardController::class, 'depot'])->name('members.deposit-card');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:retrait-compte-membre'])->group(function () {
    Route::get('/membres/retrait-carnet', [MembershipCardController::class, 'withdrawfromcard'])->name('members.withdrawfrom-card');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:decaissement'])->group(function () {
    Route::get('/gestion-decaissements', [App\Http\Controllers\DisbursementController::class, 'index'])->name('disbursement.index');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:approuver-decaissement'])->group(function () {
    Route::get('/approbation-decaissements', [App\Http\Controllers\DisbursementController::class, 'approval'])->name('disbursement.approval');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:depot-compte-membre'])->group(function () {
    Route::get('/cloture-caisse', [ClotureController::class, 'index'])->name('agent.cloture');
    Route::get('/cloture-impression/{id}', [ClotureController::class, 'exportFiche'])->name('cloture.print');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-caisse-agent'])->group(function () {
    Route::get('/ecarts-caisse', [App\Http\Controllers\EcartCaisseController::class, 'index'])->name('ecarts.caisse');
    Route::get('/ecarts-caisse-export', [App\Http\Controllers\EcartCaisseController::class, 'exportPdf'])->name('ecarts.export');
    Route::get('/rapport-performance-agents', [App\Http\Controllers\AgentReportController::class, 'index'])->name('reports.agent-performance');
    Route::get('/rapport-performance-agents-export', [App\Http\Controllers\AgentReportController::class, 'export'])->name('reports.agent-performance.export');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:effectuer-virement'])->group(function () {
    Route::get('/transfert-compte', [FundTransferController::class, 'index'])->name('transfert.ajouter');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-paye'])->group(function () {
    Route::get('/paie-salarie', [PayrollController::class, 'index'])->name('payroll.index');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-rapport-comptable'])->group(function () {
    Route::get('/comptes-comptabilite', [ComptabiliteController::class, 'index'])->name('comptabilite.comptes');
    Route::get('/type-journal', [ComptabiliteController::class, 'typeJournal'])->name('comptabilite.type_journal');
    Route::get('/journals', [ComptabiliteController::class, 'journals'])->name('comptabilite.journals');
    Route::get('/grand-livre', [ComptabiliteController::class, 'grandLivre'])->name('comptabilite.grand_livre');
    Route::get('/balances', [ComptabiliteController::class, 'balanceGenerale'])->name('comptabilite.balance');
    Route::get('/compte-resultat', [ComptabiliteController::class, 'compteResultat'])->name('comptabilite.compte_resultat');
    Route::get('/bilan', [ComptabiliteController::class, 'bilan'])->name('comptabilite.bilan');
    Route::get('/provisions', [ComptabiliteController::class, 'provisions'])->name('comptabilite.provisions');
    Route::get('/export/provisions', [App\Http\Controllers\ProvisionReportController::class, 'export'])->name('provisions.export.pdf');
    Route::get('/resultats', [ComptabiliteController::class, 'resultats'])->name('comptabilite.resultats');
    Route::get('/ratios-gestion', function () {
        return view('reports.management-ratios');
    })->name('comptabilite.ratios');
    Route::get('/indicateurs-collecteurs', [CollectorIndcatorController::class, 'index'])->name('comptabilite.collector.indicators');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-rapport-client|afficher-rapport-carnet'])->group(function () {
    Route::get('/rapport-client', [ClientStatReportController::class, 'rapportClient'])->name('rapports.clients');
    Route::get('/rapport-compte-clients-pdf', [ClientStatReportController::class, 'compteClientsPdf'])->name('rapports.compte-clients.pdf');
    Route::get('/rapport-compte-clients-excel', [ClientStatReportController::class, 'compteClientsExcel'])->name('rapports.compte-clients.excel');
    Route::get('/rapport-carnets', [ClientStatReportController::class, 'rapportCarnets'])->name('rapports.carnets');
    Route::get('/membres/overview-carnets', function () {
        return view('members.carnet-overview');
    })->name('members.carnet-overview');
    Route::get('/membres/overview-carnets/export-pdf', [ClientStatReportController::class, 'carnetOverviewPdf'])->name('members.overview-carnets.pdf');
    Route::get('/rapport-transactions', [AgentTransactionsReportController::class, 'rapportTransactions'])->name('rapports.transactions');
    Route::get('/rapport-depot-retrait', [AgentTransactionsReportController::class, 'rapportDepotRetrait'])->name('rapports.depot_retrait');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-rapport-credit'])->group(function () {
    Route::get('/rapport-hebdomadaire', [WeeklyManagementReportController::class, 'index'])->name('reports.weekly-management');
    Route::get('/rapport-hebdomadaire/export-pdf', [WeeklyManagementReportController::class, 'exportPdf'])->name('reports.weekly-management.export-pdf');
});

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:afficher-logs'])->group(function () {
    Route::get('/ai/reports/daily', [ReportAIController::class, 'index'])->name('ai.reports');
    Route::get('/ai/reports/credit', function () {
        return view('reports.ai-credit');
    })->name('ai.reports.credit');
    Route::get('/ai/reports/clients', function () {
        return view('reports.ai-clients');
    })->name('ai.reports.clients');
    Route::get('/ai/reports/sales', function () {
        return view('reports.ai-sales');
    })->name('ai.reports.sales');
    Route::get('/rapport-logs', [DashboardController::class, 'rapportLogs'])->name('rapports.logs');
    Route::get('/sessions-utilisateurs', [DashboardController::class, 'userSessions'])->name('admin.user-sessions');
    Route::get('/system/run-cron', function() {
        \Illuminate\Support\Facades\Artisan::call('check:overdue-repayments');
        return back()->with('success', 'La vérification des retards a été exécutée manuellement avec succès.');
    })->name('system.run-cron');
});

Route::get('dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'check.status', 'auth.session', 'verified'])
    ->name('dashboard');

Route::get('tableau-de-bord-decisionnel', [DecisionDashboardController::class, 'index'])
    ->middleware(['auth', 'check.status', 'auth.session', 'verified'])
    ->name('decision.dashboard');

Route::middleware(['auth', 'check.status', 'auth.session', 'permission:depot-compte-membre'])->group(function () {
    Route::get('/membres/non-collectes', [ClientsNonCollectes::class, 'index'])->name('agent.clients-non-collectes');
});

Route::view('profile', 'profile')
    ->middleware(['auth', 'check.status', 'auth.session'])
    ->name('profile');

Route::get('/notifications', [DashboardController::class, 'notifications'])
    ->middleware(['auth', 'check.status', 'auth.session'])
    ->name('notifications.index');

Route::post('/logout', function () {
    UserLogHelper::log_user_activity('Déconnexion', 'Utilisateur déconnecté');

    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect('/login');
})->name('logout');


// Web Cron Route for scheduled tasks (bypasses hosting cron limits)
// Jeton lu dans .env (CRON_RETARDS_TOKEN) ; par défaut l'ancien jeton, pour ne pas casser cron-job.org.
Route::get('/cron/executer-retards/{token}', function ($token) {
    if (! hash_equals((string) config('sauvegarde.jeton_retards'), (string) $token)) {
        abort(403, 'Accès refusé');
    }
    \Illuminate\Support\Facades\Artisan::call('check:overdue-repayments');
    return 'Vérification des retards exécutée avec succès à ' . now();
});

// Sauvegarde automatique de la base, appelée par cron-job.org (toutes les heures conseillé).
// Une seule sauvegarde par tranche de 20 h ; la réponse part tout de suite et la sauvegarde
// se fait juste après (pas de coupure par la limite de temps de cron-job.org).
Route::get('/cron/sauvegarde/{token}', function ($token) {
    $jeton = (string) config('sauvegarde.jeton_cron');
    if ($jeton === '' || ! hash_equals($jeton, (string) $token)) {
        abort(403, 'Accès refusé');
    }

    // Même appel horaire : capture du dernier jour du mois, avant la sauvegarde pour qu'elle la contienne
    if (app(\App\Services\CaptureFinDeMoisService::class)->aPrendre()) {
        dispatch(function () {
            \Illuminate\Support\Facades\Artisan::call('captures:fin-de-mois');
        })->afterResponse();
    }
    // Totaux par jour : jours manquants et derniers jours, sans effet quand tout est à jour
    dispatch(function () {
        \Illuminate\Support\Facades\Artisan::call('totaux:jour');
    })->afterResponse();

    $service = app(\App\Services\AutomaticBackupService::class);
    if (! $service->estNecessaire()) {
        return sprintf('Sauvegarde récente déjà présente (il y a %.1f h) : rien à faire. %s', $service->ageDerniereHeures(), now());
    }

    dispatch(function () {
        \Illuminate\Support\Facades\Artisan::call('backup:database', ['--si-necessaire' => true, '--origine' => 'cron']);
    })->afterResponse();

    return 'Sauvegarde lancée à ' . now();
});

// Google OAuth Routes
Route::middleware('guest')->group(function () {
    Route::get('auth/google', [\App\Http\Controllers\Auth\GoogleController::class, 'redirectToGoogle'])
        ->name('auth.google');
    Route::get('auth/google/callback', [\App\Http\Controllers\Auth\GoogleController::class, 'handleGoogleCallback'])
        ->name('auth.google.callback');
});

//Route to 404 page not found
Route::fallback(function () {
    return view('not-found');
});

require __DIR__ . '/auth.php';

// Carnets retirés et non renouvelés : clients à relancer (+ export Excel)
Route::middleware(['auth', 'check.status', 'auth.session', 'permission:voir-carnets-non-renouveles|voir-mes-carnets-non-renouveles'])->group(function () {
    Route::get('/carnets-non-renouveles', [\App\Http\Controllers\CardRenewalController::class, 'index'])->name('carnets.non-renouveles');
    Route::get('/carnets-non-renouveles/export', [\App\Http\Controllers\CardRenewalController::class, 'export'])->name('carnets.non-renouveles.export');
    Route::get('/carnets-non-renouveles/pdf', [\App\Http\Controllers\CardRenewalController::class, 'pdf'])->name('carnets.non-renouveles.pdf');
});

// Stock des carnets : chaque écriture possède également un contrôle d'autorisation métier.
Route::middleware(['auth', 'check.status', 'auth.session'])->prefix('carnets-stock')->name('card-stock.')->group(function () {
    Route::get('/', [\App\Http\Controllers\CardStockController::class, 'index'])->name('index')->middleware('permission:afficher-stock-carnets');
    Route::get('/rapport', [\App\Http\Controllers\CardStockController::class, 'index'])->name('report')->middleware('permission:afficher-rapport-stock-carnets');
    Route::get('/export', [\App\Http\Controllers\CardStockController::class, 'export'])->name('export')->middleware('permission:afficher-rapport-stock-carnets');
    Route::post('/receptions', [\App\Http\Controllers\CardStockController::class, 'receive'])->name('receive')->middleware('permission:recevoir-stock-carnets');
    Route::post('/attributions-lot', [\App\Http\Controllers\CardStockController::class, 'assignBatch'])->name('assign-batch')->middleware('permission:distribuer-stock-carnets');
    Route::post('/mouvements', [\App\Http\Controllers\CardStockController::class, 'move'])->name('move')->middleware('permission:distribuer-stock-carnets|corriger-stock-carnets');
    Route::get('/lots/{batch}/modifier', [\App\Http\Controllers\CardStockController::class, 'editBatch'])->name('edit-batch')->middleware('permission:modifier-lot-carnets');
    Route::put('/lots/{batch}', [\App\Http\Controllers\CardStockController::class, 'updateBatch'])->name('update-batch')->middleware('permission:modifier-lot-carnets');
    Route::get('/{item}/numero', [\App\Http\Controllers\CardStockController::class, 'editNumber'])->name('edit-number')->middleware('permission:modifier-numero-carnet');
    Route::put('/{item}/numero', [\App\Http\Controllers\CardStockController::class, 'updateNumber'])->name('update-number')->middleware('permission:modifier-numero-carnet');
    Route::get('/{item}', [\App\Http\Controllers\CardStockController::class, 'show'])->name('show')->middleware('permission:afficher-stock-carnets|afficher-rapport-stock-carnets');
    Route::post('/{item}/annulation', [\App\Http\Controllers\CardStockController::class, 'cancel'])->name('cancel')->middleware('permission:annuler-vente-carnet');
});
