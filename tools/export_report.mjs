import fs from "node:fs/promises";
import { SpreadsheetFile, Workbook } from "@oai/artifact-tool";

const [jsonPath, outputPath, logoPath] = process.argv.slice(2);

if (!jsonPath || !outputPath || !logoPath) {
  throw new Error("Usage: node export_report.mjs <jsonPath> <outputPath> <logoPath>");
}

const payload = JSON.parse(await fs.readFile(jsonPath, "utf8"));
const logoSvg = await fs.readFile(logoPath, "utf8");
const logoDataUrl = `data:image/svg+xml;base64,${Buffer.from(logoSvg).toString("base64")}`;

const workbook = Workbook.create();
const reportSheet = workbook.worksheets.add("Report");
const chartSheet = workbook.worksheets.add("Sheet 2 - Graph");

reportSheet.showGridLines = false;
chartSheet.showGridLines = false;

reportSheet.images.add({
  dataUrl: logoDataUrl,
  anchor: {
    from: { row: 0, col: 0 },
    extent: { widthPx: 80, heightPx: 80 }
  }
});

reportSheet.getRange("B1:G1").merge();
reportSheet.getRange("B1").values = [[payload.company_name]];
reportSheet.getRange("B2:G2").merge();
reportSheet.getRange("B2").values = [[payload.title]];
reportSheet.getRange("B3:G3").merge();
reportSheet.getRange("B3").values = [[`Date Range: ${payload.date_from || "All"} to ${payload.date_to || "All"}`]];
reportSheet.getRange("B4:G4").merge();
reportSheet.getRange("B4").values = [[`Generated: ${payload.generated_at}`]];

reportSheet.getRange("B1:G4").format = {
  font: { bold: true, color: "#16324F" },
  fill: "#F5FAFF",
  horizontalAlignment: "Center",
  verticalAlignment: "Center"
};
reportSheet.getRange("B1").format.font = { bold: true, color: "#16324F", size: 18 };
reportSheet.getRange("B2").format.font = { bold: true, color: "#1F6FEB", size: 14 };

const headerRow = 7;
const dataStartRow = headerRow + 1;
const columnCount = payload.headers.length;
const columnLetters = "ABCDEFGHIJKLMNOPQRSTUVWXYZ";
const lastColumnLetter = columnLetters[columnCount - 1];

reportSheet.getRange(`A${headerRow}:${lastColumnLetter}${headerRow}`).values = [payload.headers];
reportSheet.getRange(`A${headerRow}:${lastColumnLetter}${headerRow}`).format = {
  fill: "#1F6FEB",
  font: { bold: true, color: "#FFFFFF" },
  horizontalAlignment: "Center"
};

const formattedRows = payload.rows.map((row) => {
  if (payload.type === "sales") {
    return [
      row.record_no,
      row.record_date,
      row.customer_name,
      row.processed_by,
      Number(row.metric_one),
      Number(row.metric_two)
    ];
  }

  if (payload.type === "stock_in") {
    return [
      row.record_no,
      row.record_date,
      row.supplier_name,
      row.reference_no,
      row.processed_by,
      Number(row.metric_one),
      Number(row.metric_two)
    ];
  }

  return [
    row.record_no,
    row.record_date,
    row.processed_by,
    Number(row.metric_one),
    Number(row.metric_two),
    Number(row.metric_three),
    Number(row.metric_four)
  ];
});

if (formattedRows.length > 0) {
  reportSheet.getRange(`A${dataStartRow}:${lastColumnLetter}${dataStartRow + formattedRows.length - 1}`).values = formattedRows;
}

reportSheet.getRange(`A${headerRow}:${lastColumnLetter}${Math.max(dataStartRow, dataStartRow + formattedRows.length - 1)}`).format.borders = {
  top: { style: "Continuous", color: "#D9E2EC" },
  bottom: { style: "Continuous", color: "#D9E2EC" },
  left: { style: "Continuous", color: "#D9E2EC" },
  right: { style: "Continuous", color: "#D9E2EC" }
};

reportSheet.getRange(`B${dataStartRow}:B${Math.max(dataStartRow, dataStartRow + formattedRows.length - 1)}`).format.numberFormat = "yyyy-mm-dd";
reportSheet.getRange(`F${dataStartRow}:${lastColumnLetter}${Math.max(dataStartRow, dataStartRow + formattedRows.length - 1)}`).format.numberFormat = "#,##0.00";

reportSheet.getRange(`A${headerRow}:${lastColumnLetter}${Math.max(dataStartRow, dataStartRow + formattedRows.length - 1)}`).format.autofitColumns();

const signatureRow = dataStartRow + Math.max(formattedRows.length, 2) + 3;
reportSheet.getRange(`A${signatureRow}:C${signatureRow}`).merge();
reportSheet.getRange(`A${signatureRow}`).values = [[`Prepared by: ${payload.signed_by}`]];
reportSheet.getRange(`A${signatureRow + 1}:C${signatureRow + 1}`).merge();
reportSheet.getRange(`A${signatureRow + 1}`).values = [["______________________________"]];
reportSheet.getRange(`A${signatureRow + 2}:C${signatureRow + 2}`).merge();
reportSheet.getRange(`A${signatureRow + 2}`).values = [["Signature over printed name"]];
reportSheet.getRange(`A${signatureRow}:C${signatureRow + 2}`).format = {
  font: { bold: true, color: "#1F2933" }
};

const chartHeaders = payload.type === "inventory_count"
  ? ["Date", "Variance"]
  : ["Date", payload.type === "stock_in" ? "Total Cost" : "Total Amount"];

const chartRows = payload.rows.map((row) => {
  if (payload.type === "inventory_count") {
    return [row.record_date, Number(row.metric_four)];
  }
  return [row.record_date, Number(row.metric_two)];
});

chartSheet.getRange("A1:B1").values = [chartHeaders];
if (chartRows.length > 0) {
  chartSheet.getRange(`A2:B${chartRows.length + 1}`).values = chartRows;
}
chartSheet.getRange("A1:B1").format = {
  fill: "#147D64",
  font: { bold: true, color: "#FFFFFF" }
};

const chart = chartSheet.charts.add("line", chartSheet.getRange(`A1:B${Math.max(chartRows.length + 1, 2)}`));
chart.title = `${payload.title} Graph`;
chart.hasLegend = false;
chart.xAxis = { axisType: "textAxis" };
chart.yAxis = { numberFormatCode: "#,##0.00" };
chart.setPosition("D2", "L20");

chartSheet.getRange("A1:B20").format.autofitColumns();

const output = await SpreadsheetFile.exportXlsx(workbook);
await output.save(outputPath);
