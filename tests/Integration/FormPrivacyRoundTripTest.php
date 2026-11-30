<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Integration;

use OCA\DefectCheck\Service\FormService;
use OCA\DefectCheck\Service\LabelI18n;
use Test\TestCase;

/**
 * form.privacy round-trip: the editor writes a {locale: note} map through
 * the same applyEditable() path PUT /api/v1/admin/forms/{id} uses; the
 * persisted column must come back verbatim, feed the public descriptor
 * (report.js #dfc-privacy-note), and clear on an empty map.
 */
final class FormPrivacyRoundTripTest extends TestCase
{
	private FormService $service;
	/** @var list<int> */
	private array $createdFormIds = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->service = \OCP\Server::get(FormService::class);
	}

	protected function tearDown(): void
	{
		foreach ($this->createdFormIds as $id) {
			try {
				$this->service->delete($this->service->get($id));
			} catch (\Throwable) {
			}
		}
		parent::tearDown();
	}

	public function testPrivacyI18nPersistsResolvesAndClears(): void
	{
		$form = $this->service->create([
			'slug' => 'atlas-privacy-' . bin2hex(random_bytes(4)),
			'title' => ['en' => 'Privacy round-trip'],
			'privacy' => [
				'en' => 'We keep your report for 90 days.',
				'de' => 'Wir speichern Ihre Meldung 90 Tage.',
			],
		]);
		$this->createdFormIds[] = (int)$form->getId();

		$reloaded = $this->service->get((int)$form->getId());
		$this->assertSame(
			['en' => 'We keep your report for 90 days.', 'de' => 'Wir speichern Ihre Meldung 90 Tage.'],
			LabelI18n::decode($reloaded->getPrivacyI18n())
		);
		$this->assertSame('We keep your report for 90 days.', LabelI18n::resolve($reloaded->getPrivacyI18n(), 'en'));

		$descriptor = $this->service->publicDescriptor($reloaded, 'de');
		$this->assertSame('Wir speichern Ihre Meldung 90 Tage.', $descriptor['privacy']);

		// de-only map: a form may ship the note in one locale only.
		$this->service->update($reloaded, [
			'privacy' => ['de' => 'Nur deutsch.'],
		]);
		$onlyDe = $this->service->get((int)$form->getId());
		$this->assertSame(['de' => 'Nur deutsch.'], LabelI18n::decode($onlyDe->getPrivacyI18n()));
		// en consumers fall back to the first non-empty entry, never raw ''.
		$this->assertSame('Nur deutsch.', $this->service->publicDescriptor($onlyDe, 'en')['privacy']);

		// Empty values normalize away — clearing the editor inputs nulls the column.
		$this->service->update($onlyDe, ['privacy' => ['en' => '', 'de' => '   ']]);
		$this->assertNull($this->service->get((int)$form->getId())->getPrivacyI18n());
	}
}
