<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Db\Form;
use OCP\IL10N;

/**
 * Starter form presets (US-010): facility, construction, municipal.
 * Each returns form + field definitions ready for FormService.
 */
class PresetCatalog
{
	/** @return list<array{id:string,label:string,description:string,icon:string}> */
	public static function list(IL10N $l10n): array
	{
		return [
			['id' => 'facility', 'label' => $l10n->t('Facility management'), 'description' => $l10n->t('Building defects: lighting, heating, doors, sanitary.'), 'icon' => 'home'],
			['id' => 'construction', 'label' => $l10n->t('Construction site'), 'description' => $l10n->t('Site defects: safety, damage, missing work.'), 'icon' => 'alert-triangle'],
			['id' => 'municipal', 'label' => $l10n->t('Municipal (Mängelmelder)'), 'description' => $l10n->t('Public space: potholes, litter, broken signs, playground damage.'), 'icon' => 'map-pin'],
		];
	}

	/**
	 * @return array{form: array<string,mixed>, fields: list<array<string,mixed>>}|null
	 */
	public static function get(string $id): ?array
	{
		return match ($id) {
			'facility' => self::facility(),
			'construction' => self::construction(),
			'municipal' => self::municipal(),
			default => null,
		};
	}

	private static function facility(): array
	{
		return [
			'form' => [
				'title' => ['en' => 'Report a facility defect', 'de' => 'Gebäudemängel melden'],
				'description' => ['en' => 'Tell us what is broken and where. We take care of it.', 'de' => 'Sagen Sie uns, was kaputt ist und wo. Wir kümmern uns.'],
				'contactAllowed' => true,
				'attachmentsAllowed' => true,
				'locationAllowed' => false,
			],
			'fields' => [
				['key' => 'where', 'type' => 'select', 'required' => true,
					'label' => ['en' => 'Where is the defect?', 'de' => 'Wo ist der Mangel?'],
					'options' => ['en' => ['Hallway', 'Stairwell', 'Restroom', 'Office', 'Outdoor area', 'Other'],
						'de' => ['Flur', 'Treppenhaus', 'Toilette', 'Büro', 'Außenbereich', 'Sonstiges']]],
				['key' => 'what', 'type' => 'select', 'required' => true,
					'label' => ['en' => 'What is affected?', 'de' => 'Was ist betroffen?'],
					'options' => ['en' => ['Lighting', 'Heating', 'Door or window', 'Plumbing / sanitary', 'Elevator', 'Other'],
						'de' => ['Beleuchtung', 'Heizung', 'Tür oder Fenster', 'Sanitär', 'Aufzug', 'Sonstiges']]],
				['key' => 'details', 'type' => 'textarea', 'required' => true,
					'label' => ['en' => 'Describe the defect', 'de' => 'Beschreiben Sie den Mangel'],
					'help' => ['en' => 'What exactly is broken? Since when?', 'de' => 'Was genau ist defekt? Seit wann?']],
				['key' => 'photo', 'type' => 'photo', 'required' => false,
					'label' => ['en' => 'Photo (optional)', 'de' => 'Foto (optional)']],
			],
		];
	}

	private static function construction(): array
	{
		return [
			'form' => [
				'title' => ['en' => 'Report a site defect', 'de' => 'Baumangel melden'],
				'description' => ['en' => 'Report defects or safety issues on the construction site.', 'de' => 'Melden Sie Mängel oder Sicherheitsprobleme auf der Baustelle.'],
				'contactAllowed' => true,
				'attachmentsAllowed' => true,
				'locationAllowed' => false,
			],
			'fields' => [
				['key' => 'area', 'type' => 'text', 'required' => true,
					'label' => ['en' => 'Area / unit', 'de' => 'Bereich / Einheit'],
					'placeholder' => ['en' => 'e.g. Building B, floor 2', 'de' => 'z. B. Gebäude B, OG2']],
				['key' => 'defect_type', 'type' => 'radio', 'required' => true,
					'label' => ['en' => 'Type of report', 'de' => 'Art der Meldung'],
					'options' => ['en' => ['Defect / rework', 'Safety hazard', 'Missing work', 'Damage'],
						'de' => ['Mangel / Nachbesserung', 'Sicherheitsgefährdung', 'Fehlende Leistung', 'Schaden']]],
				['key' => 'details', 'type' => 'textarea', 'required' => true,
					'label' => ['en' => 'Description', 'de' => 'Beschreibung']],
				['key' => 'urgent', 'type' => 'checkbox', 'required' => false,
					'label' => ['en' => 'Urgent — safety relevant', 'de' => 'Dringend — sicherheitsrelevant']],
				['key' => 'photo', 'type' => 'photo', 'required' => false,
					'label' => ['en' => 'Photos (optional)', 'de' => 'Fotos (optional)']],
			],
		];
	}

	private static function municipal(): array
	{
		return [
			'form' => [
				'title' => ['en' => 'Report a defect in public space', 'de' => 'Mängel im öffentlichen Raum melden'],
				'description' => ['en' => 'Potholes, litter, broken signs — tell the city where to look.', 'de' => 'Schlaglöcher, Wildmüll, kaputte Schilder — sagen Sie der Stadt, wo sie hinschauen soll.'],
				'contactAllowed' => true,
				'attachmentsAllowed' => true,
				'locationAllowed' => true,
			],
			'fields' => [
				['key' => 'category', 'type' => 'select', 'required' => true,
					'label' => ['en' => 'What kind of defect?', 'de' => 'Welche Art von Mangel?'],
					'options' => ['en' => ['Road damage / pothole', 'Litter / illegal dumping', 'Damaged sign or bench', 'Playground damage', 'Street lighting', 'Other'],
						'de' => ['Straßenschaden / Schlagloch', 'Wildmüll / Vermüllung', 'Beschädigtes Schild oder Bank', 'Spielplatzschaden', 'Straßenbeleuchtung', 'Sonstiges']]],
				['key' => 'location', 'type' => 'location', 'required' => true,
					'label' => ['en' => 'Where is it?', 'de' => 'Wo befindet es sich?']],
				['key' => 'address_hint', 'type' => 'text', 'required' => false,
					'label' => ['en' => 'Address hint (optional)', 'de' => 'Adresshinweis (optional)'],
					'placeholder' => ['en' => 'e.g. Main Street 12, near the bus stop', 'de' => 'z. B. Hauptstraße 12, an der Bushaltestelle']],
				['key' => 'details', 'type' => 'textarea', 'required' => true,
					'label' => ['en' => 'Describe it briefly', 'de' => 'Kurze Beschreibung']],
				['key' => 'photo', 'type' => 'photo', 'required' => false,
					'label' => ['en' => 'Photo (optional)', 'de' => 'Foto (optional)']],
			],
		];
	}
}
