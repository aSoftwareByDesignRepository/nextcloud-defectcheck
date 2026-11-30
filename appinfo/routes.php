<?php

declare(strict_types=1);

return [
	'routes' => [
		// Admin pages (authenticated)
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'page#reports', 'url' => '/reports', 'verb' => 'GET'],
		['name' => 'page#qrSheet', 'url' => '/forms/{id}/qr', 'verb' => 'GET',
			'requirements' => ['id' => '\d+']],
		['name' => 'page#settingsIndex', 'url' => '/settings', 'verb' => 'GET'],
		['name' => 'page#settings', 'url' => '/settings/{section}', 'verb' => 'GET',
			'requirements' => ['section' => \OCA\DefectCheck\Service\SettingsSectionCatalog::routeRequirement()]],

		// Admin form-builder API
		['name' => 'adminApi#listForms', 'url' => '/api/v1/admin/forms', 'verb' => 'GET'],
		['name' => 'adminApi#createForm', 'url' => '/api/v1/admin/forms', 'verb' => 'POST'],
		['name' => 'adminApi#getForm', 'url' => '/api/v1/admin/forms/{id}', 'verb' => 'GET',
			'requirements' => ['id' => '\d+']],
		['name' => 'adminApi#updateForm', 'url' => '/api/v1/admin/forms/{id}', 'verb' => 'PUT',
			'requirements' => ['id' => '\d+']],
		['name' => 'adminApi#deleteForm', 'url' => '/api/v1/admin/forms/{id}', 'verb' => 'DELETE',
			'requirements' => ['id' => '\d+']],
		['name' => 'adminApi#setFields', 'url' => '/api/v1/admin/forms/{id}/fields', 'verb' => 'PUT',
			'requirements' => ['id' => '\d+']],
		['name' => 'adminApi#publishForm', 'url' => '/api/v1/admin/forms/{id}/publish', 'verb' => 'POST',
			'requirements' => ['id' => '\d+']],
		['name' => 'adminApi#unpublishForm', 'url' => '/api/v1/admin/forms/{id}/unpublish', 'verb' => 'POST',
			'requirements' => ['id' => '\d+']],
		['name' => 'adminApi#setEnabled', 'url' => '/api/v1/admin/forms/{id}/enabled', 'verb' => 'POST',
			'requirements' => ['id' => '\d+']],
		['name' => 'adminApi#listReports', 'url' => '/api/v1/admin/forms/{id}/reports', 'verb' => 'GET',
			'requirements' => ['id' => '\d+']],
		['name' => 'adminApi#reportsGeo', 'url' => '/api/v1/admin/forms/{id}/reports/geo', 'verb' => 'GET',
			'requirements' => ['id' => '\d+']],
		['name' => 'adminApi#reportByRef', 'url' => '/api/v1/admin/reports/by-ref/{ref}', 'verb' => 'GET',
			'requirements' => ['ref' => '[A-Za-z0-9-]{1,80}']],
		['name' => 'adminApi#listOrphanedReports', 'url' => '/api/v1/admin/reports/orphaned', 'verb' => 'GET'],
		['name' => 'adminApi#getReport', 'url' => '/api/v1/admin/reports/{id}', 'verb' => 'GET',
			'requirements' => ['id' => '\d+']],
		['name' => 'adminApi#importPreset', 'url' => '/api/v1/admin/presets/{presetId}', 'verb' => 'POST',
			'requirements' => ['presetId' => '[a-z-]+']],
		['name' => 'adminApi#categories', 'url' => '/api/v1/admin/ticketcheck/categories', 'verb' => 'GET'],

		// Admin settings API
		['name' => 'adminApi#getSettings', 'url' => '/api/v1/admin/settings', 'verb' => 'GET'],
		['name' => 'adminApi#directoryUsers', 'url' => '/api/v1/admin/directory/users', 'verb' => 'GET'],
		['name' => 'adminApi#directoryGroups', 'url' => '/api/v1/admin/directory/groups', 'verb' => 'GET'],
		['name' => 'adminApi#saveSettings', 'url' => '/api/v1/admin/settings', 'verb' => 'POST'],
		['name' => 'adminApi#saveLicense', 'url' => '/api/v1/admin/license', 'verb' => 'POST'],
		['name' => 'adminApi#deleteLicense', 'url' => '/api/v1/admin/license', 'verb' => 'DELETE'],

		// ── Config & data transfer (test → production) ──────────────────
		['name' => 'transfer_api#status', 'url' => '/api/admin/transfer/status', 'verb' => 'GET'],
		['name' => 'transfer_api#export', 'url' => '/api/admin/transfer/export', 'verb' => 'POST'],
		['name' => 'transfer_api#preview', 'url' => '/api/admin/transfer/preview', 'verb' => 'POST'],
		['name' => 'transfer_api#apply', 'url' => '/api/admin/transfer/apply', 'verb' => 'POST'],
		['name' => 'transfer_api#reconcile', 'url' => '/api/admin/transfer/reconcile', 'verb' => 'POST'],

		// Public surface (anonymous)
		['name' => 'publicPage#show', 'url' => '/f/{slug}', 'verb' => 'GET',
			'requirements' => ['slug' => '[a-z0-9-]{1,64}']],
		['name' => 'publicApi#getForm', 'url' => '/api/v1/forms/{slug}', 'verb' => 'GET',
			'requirements' => ['slug' => '[a-z0-9-]{1,64}']],
		['name' => 'publicApi#submit', 'url' => '/api/v1/forms/{slug}/submissions', 'verb' => 'POST',
			'requirements' => ['slug' => '[a-z0-9-]{1,64}']],
		['name' => 'publicApi#stageAttachment', 'url' => '/api/v1/forms/{slug}/attachments', 'verb' => 'POST',
			'requirements' => ['slug' => '[a-z0-9-]{1,64}']],
		['name' => 'publicApi#linkTracking', 'url' => '/api/v1/forms/{slug}/tracking', 'verb' => 'POST',
			'requirements' => ['slug' => '[a-z0-9-]{1,64}']],
	],
];
