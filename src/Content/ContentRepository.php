<?php

declare(strict_types=1);

namespace App\Content;

use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Loads content/*.yaml, validated as a whole: either every file is valid, or nothing is returned.
 */
final class ContentRepository
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $content = null;

    public function __construct(
        private readonly string $contentDir,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $name): array
    {
        return $this->all()[$name] ?? throw new UnknownContent(\sprintf('Contenu inconnu « %s ».', $name));
    }

    /**
     * @return array<string, array<string, mixed>>
     *
     * @throws InvalidContent
     */
    public function all(): array
    {
        return $this->content ??= $this->load();
    }

    public function mediaPath(string $publicPath): string
    {
        return $this->contentDir.$publicPath;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function load(): array
    {
        $errors = [];
        $content = [];
        foreach (ContentSchema::all() as $name => $schema) {
            $file = 'content/'.$name.'.yaml';
            try {
                $data = Yaml::parseFile($this->contentDir.'/'.$name.'.yaml');
            } catch (ParseException $e) {
                $errors[] = \sprintf('%s : fichier illisible (%s).', $file, $e->getMessage());
                continue;
            }
            if (!\is_array($data)) {
                $errors[] = \sprintf('%s : le fichier est vide ou mal formé.', $file);
                continue;
            }

            /** @var array<string, mixed> $data */
            $data = self::withoutEmptyValues($data);
            foreach ($this->validator->validate($data, $schema) as $violation) {
                $errors[] = \sprintf('%s : %s : %s', $file, self::fieldName($violation->getPropertyPath()), $violation->getMessage());
            }
            $content[$name] = $data;
        }

        if ([] === $errors) {
            $errors = $this->crossChecks($content);
        }
        if ([] !== $errors) {
            throw new InvalidContent($errors);
        }

        return $content;
    }

    /**
     * @param array<string, array<string, mixed>> $content
     *
     * @return list<string>
     */
    private function crossChecks(array $content): array
    {
        $errors = [];
        $placeIds = array_column(self::list($content['lieux']['lieux'] ?? []), 'id');
        foreach (self::list($content['planning']['creneaux'] ?? []) as $i => $slot) {
            if (!\in_array($slot['lieu'] ?? null, $placeIds, true)) {
                $errors[] = \sprintf('content/planning.yaml : creneaux[%d].lieu : lieu « %s » inconnu (lieux possibles : %s).', $i, self::string($slot['lieu'] ?? ''), implode(', ', array_map(self::string(...), $placeIds)));
            }
            if (self::string($slot['fin'] ?? '') <= self::string($slot['debut'] ?? '')) {
                $errors[] = \sprintf('content/planning.yaml : creneaux[%d].fin : l\'heure de fin doit être après l\'heure de début.', $i);
            }
        }

        if (true === ($content['annonce']['active'] ?? false) && !isset($content['annonce']['texte'])) {
            $errors[] = 'content/annonce.yaml : texte : une annonce active doit avoir un texte.';
        }

        $media = [['content/accueil.yaml', 'image', $content['accueil']['image'] ?? null]];
        foreach (self::list($content['coachs']['coachs'] ?? []) as $i => $coach) {
            $media[] = ['content/coachs.yaml', \sprintf('coachs[%d].photo', $i), $coach['photo'] ?? null];
        }
        foreach ($media as [$file, $field, $path]) {
            if (\is_string($path) && 1 !== preg_match('/\.(jpe?g|png|webp)$/i', $path)) {
                $errors[] = \sprintf('%s : %s : « %s » n\'est pas une photo acceptée (formats JPEG, PNG ou WebP uniquement).', $file, $field, $path);
            } elseif (\is_string($path) && !is_file($this->mediaPath($path))) {
                $errors[] = \sprintf('%s : %s : l\'image « %s » est introuvable dans content/media/.', $file, $field, $path);
            }
        }

        return $errors;
    }

    /**
     * Empty optional fields left by the admin ("" or null) are treated as absent. In a list of entries (slots,
     * coaches...), an empty entry is kept, so that errors name the entry's real position.
     *
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private static function withoutEmptyValues(array $data): array
    {
        $isList = array_is_list($data);
        $isListOfEntries = $isList && [] !== array_filter($data, \is_array(...));
        $clean = [];
        foreach ($data as $key => $value) {
            if (\is_array($value)) {
                $value = self::withoutEmptyValues($value);
            } elseif (\is_string($value)) {
                $value = trim($value);
            }
            if ($isListOfEntries || (null !== $value && '' !== $value)) {
                $clean[$key] = $value;
            }
        }

        return $isList ? array_values($clean) : $clean;
    }

    /**
     * @return list<array<mixed>>
     */
    private static function list(mixed $value): array
    {
        return \is_array($value) ? array_values(array_filter($value, \is_array(...))) : [];
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function fieldName(string $propertyPath): string
    {
        $name = preg_replace_callback('/\[([^\]]+)\]/', static fn (array $m): string => ctype_digit($m[1]) ? '['.$m[1].']' : '.'.$m[1], $propertyPath);

        return ltrim($name ?? $propertyPath, '.');
    }
}
