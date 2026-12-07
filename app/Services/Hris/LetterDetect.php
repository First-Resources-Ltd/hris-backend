<?php

namespace App\Services\Hris;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Finds the blanks of a Word format that has no merge fields yet (the user, 05-12-2026): "Nomor : ------", "Nama :", the empty
 * cells of a table (Jabatan › Lama / Baru), "mulai tanggal ------". Each blank gets a merge field suggested from its label; the
 * user checks the list, and the chosen fields are written into the format before it is saved. The blanks are found again the
 * same way when the format is saved, so a blank is known by its number.
 */
class LetterDetect
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** words of a label => field; the longest words first. "old_" / "new_" are added for the columns Lama / Baru. */
    private const WORDS = [
        'no karyawan' => 'employee_no', 'nomor karyawan' => 'employee_no', 'nomor induk' => 'employee_no', 'employee no' => 'employee_no', 'nik' => 'employee_no', 'nip' => 'employee_no',
        'nama lengkap' => 'full_name', 'nama karyawan' => 'full_name', 'nama' => 'full_name', 'name' => 'full_name',
        'tempat lahir' => 'birth_place', 'tanggal lahir' => 'birth_date', 'tgl lahir' => 'birth_date', 'masa kerja' => 'years_of_service',
        'tanggal bergabung' => 'join_date', 'tanggal masuk' => 'join_date', 'mulai bekerja' => 'join_date', 'join date' => 'join_date',
        'status karyawan' => 'employee_type', 'tipe karyawan' => 'employee_type', 'jenis karyawan' => 'employee_type',
        'jabatan' => 'job_title', 'posisi' => 'job_title', 'job title' => 'job_title',
        'golongan' => 'job_level', 'grade' => 'job_level', 'level' => 'job_level', 'tingkat' => 'job_level',
        'organisasi' => 'organization', 'departemen' => 'organization', 'department' => 'organization', 'divisi' => 'organization', 'bagian' => 'organization',
        'perusahaan' => 'company', 'company' => 'company', 'pt' => 'company',
        'lokasi' => 'location', 'penempatan' => 'location', 'location' => 'location',
        'remunerasi' => 'salary', 'gaji' => 'salary', 'upah' => 'salary',
        'pada tanggal' => 'letter_date', 'tanggal surat' => 'letter_date', 'tanggal cetak' => 'letter_date',
        'berlaku' => 'effective_date', 'terhitung' => 'effective_date', 'efektif' => 'effective_date', 'effective' => 'effective_date',
        'kerja terakhir' => 'last_working_date', 'alasan' => 'termination_reason',
        'nomor' => 'transaction_no', 'no' => 'transaction_no',
        'keterangan' => 'description', 'catatan' => 'description',
    ];

    private const OLD = ['lama', 'sebelum', 'before', 'old', 'semula'];

    private const NEW = ['baru', 'sesudah', 'after', 'new', 'menjadi'];

    public function __construct(private LetterMerge $merge)
    {
    }

    /** @return array<int, array{id:int, label:string, context:string, suggest:string}> the blanks, in the order of the format */
    public function detect(string $content, string $process): array
    {
        $fields = LetterMerge::fields($process);
        $out = [];
        $id = 0;
        $this->merge->each($content, function (DOMDocument $doc) use (&$out, &$id, $fields) {
            $last = null;
            foreach ($this->blanks($doc) as $b) {
                // a second blank of the same label without a column (Remunerasi : … …) gets no field of its own
                $suggest = $last === [$b['label'], $b['column']] && $b['column'] === '' ? '' : $this->suggest($b['label'], $b['column'], $fields);
                $last = [$b['label'], $b['column']];
                $out[] = ['id' => ++$id, 'label' => $b['label'], 'context' => $b['context'], 'suggest' => $suggest];
            }

            return false;
        });

        return $out;
    }

    /** @param array<int|string, string> $choice id of a blank => field ('' leaves it as it is) @return string the format with the fields written in */
    public function place(string $content, array $choice): string
    {
        $id = 0;

        return $this->merge->each($content, function (DOMDocument $doc) use (&$id, $choice) {
            $todo = [];
            foreach ($this->blanks($doc) as $b) {
                $f = (string) ($choice[++$id] ?? '');
                if ($f !== '') {
                    $todo[] = [$b, '{{'.$f.'}}'];
                }
            }
            // the last first, so the places of the earlier blanks of a paragraph stay right
            foreach (array_reverse($todo) as [$b, $text]) {
                $b['write']($text);
            }

            return $todo !== [];
        });
    }

    /** the field for a label, when the process knows it */
    private function suggest(string $label, string $column, array $fields): string
    {
        $l = ' '.trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($label))).' ';
        $words = self::WORDS;
        uksort($words, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($words as $w => $f) {
            if (! str_contains($l, ' '.$w.' ')) {
                continue;
            }
            $c = mb_strtolower($column);
            $side = $this->has($c, self::OLD) ? 'old_' : ($this->has($c, self::NEW) ? 'new_' : '');
            foreach (array_filter([$side ? $side.$f : null, $side === 'new_' || $f === 'salary' ? 'new_'.$f : null, $f]) as $try) {
                if (isset($fields[$try])) {
                    return $try;
                }
            }

            return '';
        }

        return '';
    }

    private function has(string $text, array $words): bool
    {
        foreach ($words as $w) {
            if (preg_match('/\b'.$w.'\b/u', $text)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, array{label:string, column:string, context:string, write:callable}> the empty cells of the tables
     * (a row with a label), then the blanks of the paragraphs: a run of dashes, dots or underscores, or a label that ends with ":"
     */
    private function blanks(DOMDocument $doc): array
    {
        $x = new DOMXPath($doc);
        $x->registerNamespace('w', self::W);
        $out = [];
        $rowsDone = [];
        $text = fn (DOMElement $n) => trim(preg_replace('/\s+/u', ' ', implode('', array_map(fn ($t) => $t->textContent, iterator_to_array($x->query('.//w:t', $n))))));
        foreach ($x->query('//w:tbl') as $tbl) {
            $head = [];
            foreach ($x->query('./w:tr', $tbl) as $r => $tr) {
                $cells = [];
                $col = 0;
                foreach ($x->query('./w:tc', $tr) as $tc) {
                    $span = (int) ($x->query('./w:tcPr/w:gridSpan', $tc)->item(0)?->getAttributeNS(self::W, 'val') ?: 1);
                    $cells[] = [$tc, $col, $text($tc)];
                    $col += max(1, $span);
                }
                $label = '';
                $found = false;
                foreach ($cells as [$tc, $c, $t]) {
                    $plain = trim($t, " :\t");
                    // the first cell with words is the label of the row; the cells before it are left alone
                    if ($label === '') {
                        $label = preg_match('/\pL/u', $plain) ? $plain : '';

                        continue;
                    }
                    if ($t === '' || preg_match('/^[\s:._\-…]*$/u', $t) && strlen($t) >= 3) {
                        $column = $head[$c] ?? '';
                        $out[] = ['label' => $label.($column !== '' ? ' ('.$column.')' : ''), 'column' => $column, 'context' => $label.' : '.($column ?: '…'),
                            'write' => fn (string $v) => $this->intoCell($doc, $tc, $tr, $v)];
                        $found = true;
                    }
                }
                if ($found) {
                    $rowsDone[spl_object_id($tr)] = true;
                }
                // a row without blanks names the columns of the rows below it (Lama | Baru)
                if (! $found) {
                    $head = [];
                    foreach ($cells as [, $c, $t]) {
                        if ($t !== '') {
                            $head[$c] = $t;
                        }
                    }
                }
            }
        }
        foreach ($x->query('//w:p') as $p) {
            $tr = $p->parentNode;
            while ($tr && ! ($tr instanceof DOMElement && $tr->localName === 'tr')) {
                $tr = $tr->parentNode;
            }
            if ($tr && isset($rowsDone[spl_object_id($tr)])) {
                continue;
            }
            $nodes = iterator_to_array($x->query('.//w:t', $p));
            $all = implode('', array_map(fn ($n) => $n->textContent, $nodes));
            if (trim($all) === '' || str_contains($all, '{{')) {
                continue;
            }
            $before = fn (int $at) => trim(implode(' ', array_slice(preg_split('/\s+/u', trim(rtrim(substr($all, 0, $at), " :\t"))), -6)));
            if (preg_match_all('/[-_.…]{3,}/u', $all, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$run, $at]) {
                    $label = $before($at);
                    $out[] = ['label' => $label, 'column' => '', 'context' => $this->cut($all), 'write' => fn (string $v) => $this->replace($nodes, $at, $at + strlen($run), $v)];
                }
            } elseif (preg_match('/^\s*([^:]{1,40}?)\s*:\s*$/u', $all, $m) && preg_match('/\pL/u', $m[1]) && ! $tr) {
                $out[] = ['label' => trim($m[1]), 'column' => '', 'context' => $this->cut($all), 'write' => fn (string $v) => $this->replace($nodes, strlen($all), strlen($all), ' '.$v)];
            }
        }

        return $out;
    }

    private function cut(string $t): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $t));

        return mb_strlen($t) > 90 ? mb_substr($t, 0, 87).'…' : $t;
    }

    /** puts $v in place of the text from $from to $to of the joined text of the pieces */
    private function replace(array $nodes, int $from, int $to, string $v): void
    {
        $at = 0;
        $done = false;
        foreach ($nodes as $n) {
            $t = $n->textContent;
            $s = $at;
            $e = $at + strlen($t);
            $at = $e;
            if ($e < $from || $s > $to || $done && $s >= $to) {
                continue;
            }
            $a = max(0, $from - $s);
            $b = min(strlen($t), $to - $s);
            $new = substr($t, 0, $a).($done ? '' : $v).substr($t, $b);
            $done = true;
            if ($new !== $t) {
                $n->textContent = $new;
                $n->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            }
        }
    }

    /** writes the field into an empty cell, in the font of the row */
    private function intoCell(DOMDocument $doc, DOMElement $tc, DOMElement $tr, string $v): void
    {
        $x = new DOMXPath($doc);
        $x->registerNamespace('w', self::W);
        $t = $x->query('.//w:t', $tc)->item(0);
        if ($t) {
            // only dashes or dots: they are replaced
            foreach ($x->query('.//w:t', $tc) as $i => $n) {
                $n->textContent = $i === 0 ? $v : '';
            }
            $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');

            return;
        }
        $p = $x->query('./w:p', $tc)->item(0) ?? $tc->appendChild($doc->createElementNS(self::W, 'w:p'));
        $r = $doc->createElementNS(self::W, 'w:r');
        $font = $x->query('.//w:r/w:rPr', $tr)->item(0);
        if ($font) {
            $r->appendChild($font->cloneNode(true));
        }
        $text = $doc->createElementNS(self::W, 'w:t');
        $text->textContent = $v;
        $text->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        $r->appendChild($text);
        $p->appendChild($r);
    }
}
