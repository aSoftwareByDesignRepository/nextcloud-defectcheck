<?php
/**
 * Shared chrome bootstrap for DefectCheck admin pages.
 * Expects: $_['pageId'], $_['pageTitle'], $_['pageHelp'], $_['pageIcon'].
 * Fills navGroups/settingsNav/urls/clientHints/roleLabel, includes page-start.
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);

use OCA\DefectCheck\Service\SettingsSectionCatalog;
use OCA\DefectCheck\Support\RouteUrlTemplate;
use OCP\IURLGenerator;

$urlGenerator = \OC::$server->get(IURLGenerator::class);
$htmlLang = str_replace('_', '-', $l->getLanguageCode());

style('defectcheck', 'common/tokens');
style('defectcheck', 'common/shell-chrome');
style('defectcheck', 'common/navigation');
style('defectcheck', 'common/mobile-nav');
style('defectcheck', 'common/app-layout');
style('defectcheck', 'common/surfaces');
style('defectcheck', 'common/badges');
style('defectcheck', 'common/dialogs');
style('defectcheck', 'common/form-controls');
style('defectcheck', 'common/field-errors');
style('defectcheck', 'common/view-components');
style('defectcheck', 'common/switch-field');
style('defectcheck', 'common/notification-surfaces');
style('defectcheck', 'common/page-patterns');
style('defectcheck', 'common/license-page');
style('defectcheck', 'app');
script('defectcheck', 'common/mobile-nav');
script('defectcheck', 'common/toasts');
script('defectcheck', 'common/field-errors');
script('defectcheck', 'common/focus-preservation');
script('defectcheck', 'common/view-components');
script('defectcheck', 'common/license-page');
script('defectcheck', 'app');

$pageId = (string)($_['pageId'] ?? 'forms');
$isAdmin = !empty($_['isAppAdmin']);

$_['navGroups'] = [[
	'label' => $l->t('DefectCheck'),
	'items' => [
		['id' => 'forms', 'label' => $l->t('Forms'), 'hint' => $l->t('Build and publish report forms'), 'href' => $urlGenerator->linkToRoute('defectcheck.page.index'), 'icon' => 'clipboard-list', 'active' => $pageId === 'forms'],
		['id' => 'reports', 'label' => $l->t('Reports'), 'hint' => $l->t('Submitted reports per form'), 'href' => $urlGenerator->linkToRoute('defectcheck.page.reports'), 'icon' => 'inbox', 'active' => $pageId === 'reports'],
	],
]];
$_['settingsNav'] = [];
foreach (SettingsSectionCatalog::all() as $sec) {
	$_['settingsNav'][] = [
		'id' => $sec['id'],
		'label' => $l->t($sec['label']),
		'href' => $urlGenerator->linkToRoute('defectcheck.page.settings', ['section' => $sec['id']]),
		'icon' => $sec['icon'],
		'active' => $pageId === 'settings-' . $sec['id'],
	];
}
$_['roleLabel'] = $isAdmin ? $l->t('App admin') : $l->t('Member');
$_['brandTitle'] = $l->t('DefectCheck');
$_['brandIcon'] = 'wrench';
$_['brandSubtitle'] = $l->t('Public defect reporting');
$_['clientHints'] = [
	'locale' => $l->getLanguageCode(),
	'htmlLang' => $htmlLang,
	'timezone' => \OC::$server->get(\OCP\IConfig::class)->getUserValue(\OC::$server->get(\OCP\IUserSession::class)->getUser()?->getUID() ?? '', 'core', 'timezone', 'UTC'),
];
$_['urls'] = array_merge([
	'home' => $urlGenerator->linkToRoute('defectcheck.page.index'),
	'apiForms' => $urlGenerator->linkToRoute('defectcheck.adminApi.listForms'),
	'apiSettings' => $urlGenerator->linkToRoute('defectcheck.adminApi.getSettings'),
	'apiCategories' => $urlGenerator->linkToRoute('defectcheck.adminApi.categories'),
	'apiLicense' => $urlGenerator->linkToRoute('defectcheck.adminApi.saveLicense'),
	'apiLicenseDelete' => $urlGenerator->linkToRoute('defectcheck.adminApi.deleteLicense'),
	'apiFormItem' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.getForm', 'id', '__ID__'),
	'apiFormUpdate' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.updateForm', 'id', '__ID__'),
	'apiFormDelete' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.deleteForm', 'id', '__ID__'),
	'apiFormFields' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.setFields', 'id', '__ID__'),
	'apiFormPublish' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.publishForm', 'id', '__ID__'),
	'apiFormUnpublish' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.unpublishForm', 'id', '__ID__'),
	'apiFormEnabled' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.setEnabled', 'id', '__ID__'),
	'apiFormReports' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.listReports', 'id', '__ID__'),
	'apiFormReportsGeo' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.reportsGeo', 'id', '__ID__'),
	'apiReportByRef' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.reportByRef', 'ref', '__REF__'),
	'apiReportsOrphaned' => $urlGenerator->linkToRoute('defectcheck.adminApi.listOrphanedReports'),
	'apiReport' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.getReport', 'id', '__ID__'),
	'qrSheet' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.page.qrSheet', 'id', '__ID__'),
	'ticketShow' => \OC::$server->get(\OCP\App\IAppManager::class)->isEnabledForUser('ticketcheck')
		? RouteUrlTemplate::for($urlGenerator, 'ticketcheck.ticket.show', 'id', '__ID__')
		: null,
	'apiPreset' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.adminApi.importPreset', 'presetId', '__PRESET__', 'facility'),
	'apiDirectoryUsers' => $urlGenerator->linkToRoute('defectcheck.adminApi.directoryUsers'),
	'apiDirectoryGroups' => $urlGenerator->linkToRoute('defectcheck.adminApi.directoryGroups'),
	'publicForm' => RouteUrlTemplate::for($urlGenerator, 'defectcheck.publicPage.show', 'slug', '__SLUG__', 'dfc0'),
	'settings' => $urlGenerator->linkToRoute('defectcheck.page.settingsIndex'),
], $_['urls'] ?? []);
$_['footerPartial'] = __DIR__ . '/../parts/feedback-nav-footer.php';

include __DIR__ . '/../common/page-start.php';
