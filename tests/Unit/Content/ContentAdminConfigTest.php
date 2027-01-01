<?php

declare(strict_types=1);

namespace App\Tests\Unit\Content;

use App\Content\ContentSchema;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\Collection;
use Symfony\Component\Validator\Constraints\Existence;
use Symfony\Component\Validator\Constraints\Required;
use Symfony\Component\Yaml\Yaml;

/**
 * The admin forms and the build validation describe the same files: a field required by one and optional in the
 * other would let the club publish content that then breaks the build.
 */
final class ContentAdminConfigTest extends TestCase
{
    public function testEveryContentFileHasExactlyOneAdminForm(): void
    {
        $declared = [];
        foreach ($this->adminFiles() as $file) {
            $declared[] = $file['file'];
        }
        $expected = array_map(static fn (string $name): string => 'content/'.$name.'.yaml', array_keys(ContentSchema::all()));
        $onDisk = array_map(static fn (string $path): string => 'content/'.basename($path), glob(\dirname(__DIR__, 3).'/content/*.yaml') ?: []);

        sort($declared);
        sort($expected);
        sort($onDisk);
        self::assertSame($expected, $declared);
        self::assertSame($expected, $onDisk);
    }

    public function testAdminFieldsMatchTheValidationSchema(): void
    {
        $schemas = ContentSchema::all();
        foreach ($this->adminFiles() as $file) {
            $name = basename($file['file'], '.yaml');
            self::assertSame(
                self::describeSchema($schemas[$name]),
                self::describeAdmin($file['fields']),
                \sprintf('Le formulaire /admin de %s ne correspond pas à ContentSchema.', $file['file']),
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function describeSchema(Collection $collection): array
    {
        $fields = [];
        foreach ($collection->fields as $name => $field) {
            \assert($field instanceof Existence);
            $nested = null;
            foreach (self::constraints($field->constraints) as $constraint) {
                if ($constraint instanceof Collection) {
                    $nested = self::describeSchema($constraint);
                }
                if ($constraint instanceof All) {
                    foreach (self::constraints($constraint->constraints) as $inner) {
                        if ($inner instanceof Collection) {
                            $nested = self::describeSchema($inner);
                        }
                    }
                }
            }
            $fields[(string) $name] = ['required' => $field instanceof Required, 'fields' => $nested];
        }
        ksort($fields);

        return $fields;
    }

    /**
     * @param Constraint|array<mixed> $constraints
     *
     * @return list<Constraint>
     */
    private static function constraints(Constraint|array $constraints): array
    {
        return array_values(array_filter(\is_array($constraints) ? $constraints : [$constraints], static fn (mixed $c): bool => $c instanceof Constraint));
    }

    /**
     * @param list<array<string, mixed>> $adminFields
     *
     * @return array<string, mixed>
     */
    private static function describeAdmin(array $adminFields): array
    {
        $fields = [];
        foreach ($adminFields as $field) {
            $children = $field['fields'] ?? null;
            $name = $field['name'] ?? null;
            self::assertIsString($name);
            $fields[$name] = [
                'required' => false !== ($field['required'] ?? true),
                'fields' => \is_array($children) ? self::describeAdmin(self::listOfFields($children)) : null,
            ];
        }
        ksort($fields);

        return $fields;
    }

    /**
     * @return list<array{file: string, fields: list<array<string, mixed>>}>
     */
    private function adminFiles(): array
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 3).'/admin/config.yml');
        self::assertIsArray($config);
        $files = [];
        foreach (self::listOfFields($config['collections'] ?? []) as $collection) {
            foreach (self::listOfFields($collection['files'] ?? []) as $file) {
                self::assertIsString($file['file'] ?? null);
                $files[] = ['file' => $file['file'], 'fields' => self::listOfFields($file['fields'] ?? [])];
            }
        }

        return $files;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function listOfFields(mixed $value): array
    {
        self::assertIsArray($value);
        $list = [];
        foreach ($value as $item) {
            self::assertIsArray($item);
            $list[] = array_filter($item, static fn (int|string $key): bool => \is_string($key), \ARRAY_FILTER_USE_KEY);
        }

        return $list;
    }
}
