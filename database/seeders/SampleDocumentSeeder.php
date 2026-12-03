<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\DocumentStorage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class SampleDocumentSeeder extends Seeder
{
    public function run(DocumentStorage $documents): void
    {
        $actor = (new User)->forceFill(['id' => 0, 'name' => 'Sample library', 'document_role' => 'admin']);
        $disk = Storage::disk('local');
        $disk->makeDirectory('documents');
        $topics = ['Operations', 'Finance', 'Training', 'Projects', 'Quality', 'Facilities', 'People', 'Support', 'Planning', 'Procurement'];

        for ($number = 1; $number <= 100; $number++) {
            $title = sprintf('%s sample %03d', $topics[($number - 1) % count($topics)], $number);
            $extension = ['docx', 'xlsx', 'pdf'][($number - 1) % 3];
            $name = $title.'.'.$extension;
            if (DB::table('documents')->where('name_key', mb_strtolower($name))->exists()) {
                continue;
            }

            $bytes = match ($extension) {
                'docx' => $this->word($title),
                'xlsx' => $this->spreadsheet($title, $number),
                'pdf' => $this->pdf($title),
            };
            if (! $disk->put('documents/'.$name, $bytes)) {
                throw new RuntimeException('Could not write '.$name);
            }
            DB::transaction(fn () => $documents->save($name, $bytes, $actor));
        }
    }

    private function word(string $title): string
    {
        return $this->archive('word/document.xml', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml', [
            'word/document.xml' => '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
                .'<w:p><w:r><w:rPr><w:b/><w:sz w:val="38"/></w:rPr><w:t>'.$title.'</w:t></w:r></w:p>'
                .'<w:p><w:r><w:t>This sample is for practising checkout, editing, and version history.</w:t></w:r></w:p>'
                .'<w:p><w:r><w:t>Add a short note and save the document to create a new revision.</w:t></w:r></w:p>'
                .'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/></w:sectPr></w:body></w:document>',
        ]);
    }

    private function spreadsheet(string $title, int $number): string
    {
        $relationship = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $spreadsheet = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

        return $this->archive('xl/workbook.xml', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml', [
            'xl/workbook.xml' => '<workbook xmlns="'.$spreadsheet.'" xmlns:r="'.$relationship.'"><sheets><sheet name="Sample data" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $this->relationship($relationship.'/worksheet', 'worksheets/sheet1.xml'),
            'xl/worksheets/sheet1.xml' => '<worksheet xmlns="'.$spreadsheet.'"><sheetData>'
                .'<row r="1"><c r="A1" t="inlineStr"><is><t>'.$title.'</t></is></c></row>'
                .'<row r="2"><c r="A2" t="inlineStr"><is><t>Units</t></is></c><c r="B2"><v>'.$number.'</v></c></row>'
                .'<row r="3"><c r="A3" t="inlineStr"><is><t>Unit cost</t></is></c><c r="B3"><v>12</v></c></row>'
                .'<row r="4"><c r="A4" t="inlineStr"><is><t>Total</t></is></c><c r="B4"><f>B2*B3</f><v>'.($number * 12).'</v></c></row>'
                .'</sheetData></worksheet>',
        ], '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>');
    }

    private function relationship(string $type, string $target): string
    {
        return '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="'.$type.'" Target="'.$target.'"/></Relationships>';
    }

    /** @param array<string,string> $entries */
    private function archive(string $part, string $type, array $entries, string $extra = ''): string
    {
        $temporary = tempnam(sys_get_temp_dir(), 'docs-seed-');
        if ($temporary === false) {
            throw new RuntimeException('Could not allocate a sample document.');
        }
        try {
            $zip = new ZipArchive;
            if ($zip->open($temporary, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the sample archive.');
            }
            $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/'.$part.'" ContentType="'.$type.'"/>'.$extra.'</Types>');
            $zip->addFromString('_rels/.rels', $this->relationship('http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument', $part));
            foreach ($entries as $name => $body) {
                $zip->addFromString($name, $body);
            }
            $zip->close();
            $bytes = file_get_contents($temporary);
            if ($bytes === false) {
                throw new RuntimeException('Could not read the sample archive.');
            }

            return $bytes;
        } finally {
            unlink($temporary);
        }
    }

    private function pdf(string $title): string
    {
        $body = "BT /F1 23 Tf 58 740 Td ($title) Tj /F1 12 Tf 0 -36 Td (Sample document for staff permissions and version history.) Tj ET\n";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($body)." >>\nstream\n".$body.'endstream',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
