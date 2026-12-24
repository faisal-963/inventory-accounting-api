/**
 * Saves a table as a CSV file that Excel opens directly, Arabic included.
 *
 *   downloadCsv('stock', ['SKU', 'Quantity'], [['GLS-4MM', 12], ['HNG-STD', 80]])
 */
export function downloadCsv(name, headings, rows) {
    const text = [headings, ...rows].map((row) => row.map(cell).join(',')).join('\r\n');
    const file = new Blob(['\uFEFF', text], { type: 'text/csv;charset=utf-8' }); // \uFEFF tells Excel that the file is UTF-8

    const link = document.createElement('a');
    link.href = URL.createObjectURL(file);
    link.download = `${name}-${new Date().toLocaleDateString('en-CA')}.csv`;
    link.click();
    URL.revokeObjectURL(link.href);
}

function cell(value) {
    let text = String(value ?? '');
    // Excel would run a text that starts like this as a formula. Real numbers, such as -5, stay numbers.
    if (/^[=+\-@\t\r]/.test(text) && Number.isNaN(Number(text))) text = `'${text}`;
    return `"${text.replaceAll('"', '""')}"`;
}
