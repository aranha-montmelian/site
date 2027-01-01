<?php

declare(strict_types=1);

namespace App\Content;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One schema per file of content/. Keep in sync with admin/config.yml: ContentAdminConfigTest fails when they diverge.
 */
final class ContentSchema
{
    public const array DAYS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    public const array AUDIENCES = ['kids', 'adultes', 'tous'];

    /**
     * @return array<string, Assert\Collection>
     */
    public static function all(): array
    {
        return [
            'planning' => new Assert\Collection([
                'saison' => self::text(),
                'mention' => self::optionalText(),
                'notes' => new Assert\Optional([new Assert\Type('list'), new Assert\All(self::text())]),
                'creneaux' => [new Assert\Type('list'), new Assert\Count(min: 1), new Assert\All([new Assert\Collection([
                    'jour' => [new Assert\NotBlank(), new Assert\Choice(choices: self::DAYS)],
                    'debut' => self::time(),
                    'fin' => self::time(),
                    'cours' => self::text(),
                    'public' => [new Assert\NotBlank(), new Assert\Choice(choices: self::AUDIENCES)],
                    'lieu' => self::text(),
                ])])],
            ]),
            'lieux' => new Assert\Collection([
                'lieux' => [new Assert\Type('list'), new Assert\Count(min: 1), new Assert\All([new Assert\Collection([
                    'id' => [new Assert\NotBlank(), new Assert\Regex('/^[a-z0-9-]+$/', 'Identifiant : lettres minuscules, chiffres et tirets seulement.')],
                    'nom' => self::text(),
                    'adresse' => self::text(),
                    'carte' => self::optionalUrl(),
                ])])],
            ]),
            'tarifs' => new Assert\Collection([
                'periode' => self::text(),
                'mention' => self::optionalText(),
                'tarifs' => [new Assert\Type('list'), new Assert\Count(min: 1), new Assert\All([new Assert\Collection([
                    'categorie' => self::text(),
                    'prix' => [new Assert\NotBlank(), new Assert\Type('numeric'), new Assert\PositiveOrZero()],
                    'precision' => self::optionalText(),
                ])])],
            ]),
            'inscription' => new Assert\Collection([
                'adulte' => new Assert\Collection([
                    'titre' => self::text(),
                    'texte' => self::optionalText(),
                    'lien_formulaire' => self::url(),
                ]),
                'enfants' => new Assert\Collection([
                    'titre' => self::text(),
                    'texte' => self::optionalText(),
                    'contact_nom' => self::optionalText(),
                    'contact_role' => self::optionalText(),
                    'email' => new Assert\Optional([new Assert\Email()]),
                    'instagram' => self::optionalUrl(),
                    'facebook' => self::optionalUrl(),
                ]),
            ]),
            'coachs' => new Assert\Collection([
                'coachs' => new Assert\Optional([new Assert\Type('list'), new Assert\All([new Assert\Collection([
                    'nom' => self::text(),
                    'role' => self::optionalText(),
                    'photo' => self::optionalMedia(),
                    'presentation' => self::optionalText(),
                    'instagram' => self::optionalUrl(),
                ])])]),
            ]),
            'accueil' => new Assert\Collection([
                'image' => self::media(),
                'image_alt' => self::text(),
                'slogan' => self::text(),
                'presentation' => self::text(),
                'rejoindre' => self::text(),
            ]),
            'club' => new Assert\Collection([
                'histoire' => self::text(),
            ]),
            'annonce' => new Assert\Collection([
                'active' => [new Assert\NotNull(), new Assert\Type('bool')],
                'texte' => self::optionalText(),
                'lien' => self::optionalUrl(),
            ]),
            'contacts' => new Assert\Collection([
                'email' => [new Assert\NotBlank(), new Assert\Email()],
                'instagram' => self::url(),
                'facebook' => self::optionalUrl(),
            ]),
            'mentions' => new Assert\Collection([
                'association' => self::optionalText(),
                'siege' => self::optionalText(),
                'rna' => self::optionalText(),
                'directeur_publication' => self::optionalText(),
            ]),
        ];
    }

    /**
     * @return list<Constraint>
     */
    private static function text(): array
    {
        return [new Assert\NotBlank(), new Assert\Type('string')];
    }

    private static function optionalText(): Assert\Optional
    {
        return new Assert\Optional([new Assert\Type('string')]);
    }

    /**
     * @return list<Constraint>
     */
    private static function url(): array
    {
        return [new Assert\NotBlank(), new Assert\Url(protocols: ['https'], requireTld: true, message: 'Adresse web invalide : elle doit commencer par https://.')];
    }

    private static function optionalUrl(): Assert\Optional
    {
        return new Assert\Optional([new Assert\Url(protocols: ['https'], requireTld: true, message: 'Adresse web invalide : elle doit commencer par https://.')]);
    }

    /**
     * @return list<Constraint>
     */
    private static function time(): array
    {
        return [new Assert\NotBlank(), new Assert\Regex('/^([01]\d|2[0-3]):[0-5]\d$/', 'Heure invalide : format attendu HH:MM, par exemple 18:30.')];
    }

    /**
     * @return list<Constraint>
     */
    private static function media(): array
    {
        return [new Assert\NotBlank(), new Assert\Regex('#^/media/[^/]+$#', 'Image invalide : choisissez une image de la médiathèque.')];
    }

    private static function optionalMedia(): Assert\Optional
    {
        return new Assert\Optional([new Assert\Regex('#^/media/[^/]+$#', 'Image invalide : choisissez une image de la médiathèque.')]);
    }
}
