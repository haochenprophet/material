<?php
declare(strict_types=1);

/** 生成需求导入标准 XLSX 模板（首个工作表，inlineStr）。 */
final class XlsxTemplateBuilder
{
    public static function xlsx(): string
    {
        $headers = ['需求标题', '物料类别', '技术规格', '品质要求', '报价截止日', '打包价格', '币种', '料号', '物料名称', '品牌', '封装', '参数', '数量', '单位', '目标单价', '到货日期', '备注'];
        $example = ['示例：2026Q4 连接器采购', 'connector', '规格描述', '原厂/COC/批次追溯', '2026-12-31', '100000', 'CNY', 'TE-170364-1', '4Pin连接器', 'TE', 'DIP-4', '4Pin/5A', '1000', 'pcs', '1.85', '2026-12-20', '示例行，可删除'];
        $rowsXml = '';
        foreach ([$headers, $example] as $rowIndex => $row) {
            $rowsXml .= '<row r="' . ($rowIndex + 1) . '">';
            foreach ($row as $colIndex => $value) {
                $cell = self::columnName($colIndex + 1) . ($rowIndex + 1);
                $rowsXml .= '<c r="' . $cell . '" t="inlineStr"><is><t>' . htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
            }
            $rowsXml .= '</row>';
        }
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $rowsXml . '</sheetData></worksheet>';
        $tmp = tempnam(sys_get_temp_dir(), 'demand-xlsx-');
        if ($tmp === false) { throw new RuntimeException('模板临时文件创建失败'); }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { @unlink($tmp); throw new RuntimeException('模板生成失败'); }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="需求导入模板" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
        $data = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $data;
    }

    private static function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)) . $name;
            $number = intdiv($number, 26);
        }
        return $name;
    }
}
