<?php

namespace App\Services;

use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Imports questions from a CSV or Excel (.xlsx/.xls) file into a quiz.
 *
 * Columns (header row, any order, case-insensitive):
 *   type, question, option_a … option_f (or "options" separated by |),
 *   correct, points, category, difficulty, explanation, sample_answer
 *
 * correct: MCQ → letters "A" or "A,C" (or 1-based numbers, or the option text)
 *          True/False → true / false
 */
class QuestionImporter
{
    public const TEMPLATE_HEADER = [
        'type', 'question', 'option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'option_f',
        'correct', 'points', 'category', 'difficulty', 'explanation', 'sample_answer',
    ];

    private const TYPE_ALIASES = [
        'multiple_choice' => 'multiple_choice', 'multiple choice' => 'multiple_choice', 'mcq' => 'multiple_choice', 'mc' => 'multiple_choice',
        'true_false' => 'true_false', 'true/false' => 'true_false', 'true false' => 'true_false', 'tf' => 'true_false', 'boolean' => 'true_false',
        'short_answer' => 'short_answer', 'short answer' => 'short_answer', 'short' => 'short_answer',
        'essay' => 'essay', 'long_answer' => 'essay', 'long answer' => 'essay', 'long' => 'essay',
    ];

    /**
     * @return array{created:int, errors:array<int,string>}
     */
    public function import(Quiz $quiz, string $path, ?string $extension = null): array
    {
        $rows = $this->readRows($path, $extension);

        if (count($rows) < 1) {
            return ['created' => 0, 'errors' => [1 => 'The file is empty.']];
        }

        $header = array_map(fn ($h) => Str::snake(strtolower(trim((string) $h))), array_shift($rows));

        foreach (['type', 'question'] as $required) {
            if (! in_array($required, $header, true)) {
                return ['created' => 0, 'errors' => [1 => "Missing required column \"{$required}\". Please use the template."]];
            }
        }

        $errors = [];
        $valid = [];
        $line = 1;

        foreach ($rows as $row) {
            $line++;

            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue; // blank line
            }

            $data = [];
            foreach ($header as $i => $col) {
                $data[$col] = isset($row[$i]) ? trim((string) $row[$i]) : '';
            }

            try {
                $valid[] = $this->buildQuestion($data);
            } catch (\InvalidArgumentException $e) {
                $errors[$line] = $e->getMessage();
            }
        }

        $created = 0;

        DB::transaction(function () use ($quiz, $valid, &$created) {
            $order = (int) $quiz->questions()->max('order');

            foreach ($valid as $attributes) {
                $quiz->questions()->create($attributes + ['order' => ++$order]);
                $created++;
            }
        });

        return ['created' => $created, 'errors' => $errors];
    }

    /** CSV content for the downloadable template. */
    public static function templateCsv(): string
    {
        $rows = [
            self::TEMPLATE_HEADER,
            ['multiple_choice', 'What is the capital of France?', 'Berlin', 'Paris', 'Rome', 'Madrid', '', '', 'B', '1', 'Geography', 'easy', 'Paris has been the capital since 987.', ''],
            ['multiple_choice', 'Which of these are prime numbers? (select all)', '2', '4', '7', '9', '', '', 'A,C', '2', 'Maths', 'medium', '', ''],
            ['true_false', 'The earth orbits the sun.', '', '', '', '', '', '', 'true', '1', 'Science', 'easy', '', ''],
            ['short_answer', 'Name the chemical symbol for water.', '', '', '', '', '', '', '', '2', 'Science', 'easy', '', 'H2O'],
            ['essay', 'Explain the causes of the First World War.', '', '', '', '', '', '', '', '10', 'History', 'hard', '', 'Mention alliances, militarism, imperialism, nationalism.'],
        ];

        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function buildQuestion(array $data): array
    {
        $typeKey = strtolower($data['type'] ?? '');
        $type = self::TYPE_ALIASES[$typeKey] ?? null;
        if (! $type) {
            throw new \InvalidArgumentException("Unknown type \"{$data['type']}\". Use multiple_choice, true_false, short_answer or essay.");
        }

        $text = $data['question'] ?? '';
        if (mb_strlen($text) < 5) {
            throw new \InvalidArgumentException('Question text must be at least 5 characters.');
        }

        $points = ($data['points'] ?? '') === '' ? 1 : $data['points'];
        if (! ctype_digit((string) $points) || (int) $points < 1) {
            throw new \InvalidArgumentException('Points must be a whole number of at least 1.');
        }

        $difficulty = strtolower($data['difficulty'] ?? '') ?: 'medium';
        if (! in_array($difficulty, Question::DIFFICULTIES, true)) {
            throw new \InvalidArgumentException("Difficulty must be easy, medium or hard (got \"{$data['difficulty']}\").");
        }

        $attributes = [
            'type' => $type,
            'question_text' => $text,
            'points' => (int) $points,
            'category' => ($data['category'] ?? '') !== '' ? Str::limit($data['category'], 100, '') : null,
            'difficulty' => $difficulty,
            'explanation' => ($data['explanation'] ?? '') !== '' ? $data['explanation'] : null,
            'options' => null,
            'correct_answers' => null,
            'sample_answer' => null,
        ];

        if ($type === 'multiple_choice') {
            $options = $this->collectOptions($data);
            if (count($options) < 2) {
                throw new \InvalidArgumentException('Multiple choice questions need at least 2 options.');
            }
            $attributes['options'] = $options;
            $attributes['correct_answers'] = $this->parseCorrectOptions($data['correct'] ?? '', $options);
        } elseif ($type === 'true_false') {
            $value = strtolower($data['correct'] ?? '');
            $map = ['true' => 'true', 't' => 'true', 'yes' => 'true', '1' => 'true', 'false' => 'false', 'f' => 'false', 'no' => 'false', '0' => 'false'];
            if (! isset($map[$value])) {
                throw new \InvalidArgumentException('True/False questions need "correct" set to true or false.');
            }
            $attributes['options'] = ['True', 'False'];
            $attributes['correct_answers'] = [$map[$value]];
        } else {
            $attributes['sample_answer'] = ($data['sample_answer'] ?? '') !== '' ? $data['sample_answer'] : null;
        }

        return $attributes;
    }

    private function collectOptions(array $data): array
    {
        $options = [];
        foreach (range('a', 'j') as $letter) {
            $value = $data["option_{$letter}"] ?? '';
            if ($value !== '') {
                $options[] = $value;
            }
        }

        if (! $options && ($data['options'] ?? '') !== '') {
            $options = array_values(array_filter(array_map('trim', explode('|', $data['options'])), fn ($o) => $o !== ''));
        }

        return $options;
    }

    private function parseCorrectOptions(string $raw, array $options): array
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/[,;|]/', $raw)), fn ($p) => $p !== ''));
        if (! $parts) {
            throw new \InvalidArgumentException('Multiple choice questions need a "correct" value, e.g. B or A,C.');
        }

        $indexes = [];
        foreach ($parts as $part) {
            if (preg_match('/^[A-Za-z]$/', $part)) {
                $index = ord(strtoupper($part)) - ord('A');
            } elseif (ctype_digit($part)) {
                $index = (int) $part - 1;
            } else {
                $index = array_search(mb_strtolower($part), array_map('mb_strtolower', $options), true);
                $index = $index === false ? -1 : $index;
            }

            if ($index < 0 || $index >= count($options)) {
                throw new \InvalidArgumentException("Correct answer \"{$part}\" doesn't match any option.");
            }
            $indexes[] = $index;
        }

        $indexes = array_values(array_unique($indexes));
        sort($indexes);

        return $indexes;
    }

    /** @return array<int, array<int, string>> */
    private function readRows(string $path, ?string $extension): array
    {
        $extension = strtolower($extension ?: pathinfo($path, PATHINFO_EXTENSION));

        if (in_array($extension, ['xlsx', 'xls', 'ods'], true)) {
            if (! class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
                throw new \RuntimeException('Excel import needs phpoffice/phpspreadsheet. Save the sheet as CSV instead.');
            }

            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();

            return array_map(
                fn ($row) => array_map(fn ($v) => $v === null ? '' : (string) $v, $row),
                $sheet->toArray(null, true, false, false)
            );
        }

        $rows = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return [];
        }

        // Strip a UTF-8 BOM (Excel adds one when saving CSV).
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }
}
