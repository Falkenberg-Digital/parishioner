<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Localisation;

use App\Platform\Audit\AuditTrail;
use App\Platform\Localisation\ContentTranslations;
use App\Platform\Localisation\Regional;
use App\Platform\Localisation\TranslatableFields;
use App\Platform\Localisation\Translation;
use App\Platform\Localisation\TranslationProblem;
use App\Platform\Localisation\TranslationSource;
use App\Platform\Time\Clock;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

/**
 * The tenant's `content_translations` (ADR-0060 item 3). A translation records the hash of the
 * original it was made from, so a changed original leaves it outdated rather than lost (item 4).
 */
final readonly class TranslationTable implements ContentTranslations
{
    public const string TABLE = 'content_translations';

    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private AuditTrail $audit,
        private Regional $regional,
        private TranslatableFields $fields,
    ) {}

    public function in(string $type, string $field, string $locale): array
    {
        $texts = [];
        foreach ($this->rows($type, $field)->where('locale', $locale)->get(['entity_id', 'text'])->all() as $row) {
            $texts[self::int($row->entity_id ?? null)] = self::text($row->text ?? null);
        }

        return $texts;
    }

    public function of(string $type, string $field, array $originals): array
    {
        $translations = [];
        $rows = $this->rows($type, $field)->whereIn('entity_id', array_keys($originals))->orderBy('locale')->get()->all();
        foreach ($rows as $row) {
            $id = self::int($row->entity_id ?? null);
            $locale = self::text($row->locale ?? null);
            $translations[$id][$locale] = new Translation(
                $locale,
                self::text($row->text ?? null),
                TranslationSource::from(self::text($row->source ?? null)),
                self::text($row->original_hash ?? null) === Translation::hashOf($originals[$id] ?? null),
            );
        }

        return $translations;
    }

    public function save(string $type, int $id, string $field, string $locale, string $text, ?string $original, TranslationSource $source, ?int $account): ?TranslationProblem
    {
        $registered = $this->fields->find($type, $field);
        $text = trim($text);
        $problem = match (true) {
            $registered === null => TranslationProblem::UnknownField,
            ! in_array($locale, $this->regional->current()->enabled, true) => TranslationProblem::NotEnabled,
            mb_strlen($text) > $registered->length => TranslationProblem::TooLong,
            default => null,
        };
        if ($problem !== null) {
            return $problem;
        }

        return $this->db()->transaction(function () use ($type, $id, $field, $locale, $text, $original, $source, $account): ?TranslationProblem {
            $key = ['entity_type' => $type, 'entity_id' => $id, 'field' => $field, 'locale' => $locale];
            $stored = $this->db()->table(self::TABLE)->where($key)->lockForUpdate()->first();
            $before = $stored === null ? null : ['locale' => $locale, 'text' => self::text($stored->text ?? null), 'source' => self::text($stored->source ?? null)];
            if ($source === TranslationSource::Machine && ($before['source'] ?? null) === TranslationSource::Person->value) {
                return TranslationProblem::MadeByPerson;
            }
            if ($text === '') {
                if ($stored !== null) {
                    $this->db()->table(self::TABLE)->where($key)->delete();
                    $this->audit->record('translations.removed', $type, $id, $before + ['field' => $field]);
                }

                return null;
            }
            $hash = Translation::hashOf($original);
            if ($before !== null && $before['text'] === $text && $before['source'] === $source->value && self::text($stored->original_hash ?? null) === $hash) {
                return null;
            }
            $this->db()->table(self::TABLE)->updateOrInsert($key, [
                'text' => $text,
                'source' => $source->value,
                'original_hash' => $hash,
                'saved_by' => $account,
                'saved_at' => $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            ]);
            $this->audit->record('translations.saved', $type, $id, $before, ['field' => $field, 'locale' => $locale, 'text' => $text, 'source' => $source->value]);

            return null;
        });
    }

    public function missing(string $locale): array
    {
        $missing = [];
        foreach ($this->fields->all() as $field) {
            $originals = $field->originals();
            $translations = $this->of($field->type, $field->field, $originals);
            foreach ($originals as $id => $original) {
                $translation = $translations[$id][$locale] ?? null;
                if ($original !== null && ($translation === null || ! $translation->current)) {
                    $missing[] = ['type' => $field->type, 'field' => $field->field, 'id' => $id, 'original' => $original, 'outdated' => $translation !== null];
                }
            }
        }

        return $missing;
    }

    private function rows(string $type, string $field): Builder
    {
        return $this->db()->table(self::TABLE)->where('entity_type', $type)->where('field', $field);
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
