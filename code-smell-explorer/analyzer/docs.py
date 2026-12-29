"""Traceability: which analysed classes are referenced by MAIN-SEQUENCE.md / DOWNLOAD-SEQUENCE.md."""

MAIN = {
    "app\\library\\Main": "Orchestrator: createLaporan, createListEvent, makeDeferredImport, makeAmortisasiV2, makePsbTunai, makeDeferredTunai, makeAmortisasiTunaiV2",
    "app\\library\\Task": "Task::run() spawns the background `nohup php deferred <command>` processes",
    "app\\models\\Laporan": "Report period record (ID = YYYYMM), status field",
    "app\\models\\Rekap": "Rekap Billing import table",
    "app\\models\\Psb": "PSB records (amortised), source_id 1 / 3",
    "app\\models\\PsbNotAmortized": "PSB records that are not amortised",
    "app\\models\\PsbSummary": "PSB summary statistics",
    "app\\models\\Deferred": "Deferred revenue records",
    "app\\models\\Amortisasi": "Amortisation records",
    "app\\models\\PsbTunai": "PSB Tunai (cash) import table",
    "app\\controllers\\LaporanController": "Implied: routes /laporan/create, upload, restart-proses, recalculate, check-proses",
    "app\\commands\\EventCreateController": "Implied: background commands event-create/* (psb-import, deferred-import, amortisasi, ...)",
}

DOWNLOAD = {
    "app\\controllers\\DownloadController": "Subject of the analysis (38 actions)",
    "app\\models\\User": "Creator (User::findByNik)",
    "app\\models\\Users": "Reviewer (role = 2)",
    "app\\models\\Laporan": "Source record loaded by findLaporan",
    "app\\models\\FileChurn": "Source record for churn downloads",
    "app\\models\\Produk": "Product definition (getLatest, koreksi umur)",
    "app\\models\\TipeProduk": "Product type, cariPsb / cariProduk (SaldoKkpV2, KoreksiUmurV2)",
    "app\\models\\Psb": "mapProductGroup, determineTipeFrom, PSB rows",
    "app\\models\\Amortisasi": "Repository for amortisation KKP / journals",
    "app\\models\\Deferred": "Repository for deferred KKP / journals",
    "app\\models\\SaldoPdd": "Repository for saldo PDD",
    "app\\models\\Churn": "Churn repository",
    "app\\models\\ChurnAmortisasi": "Churn amortisation repository",
    "app\\models\\JurnalMap": "Journal map / memo+SAP headers",
    "app\\models\\NewJurnalMap": "Journal map for 2021-12 .. 2022-01",
    "app\\models\\BusinessArea": "Business area repository",
    "app\\models\\ListItem": "List item download source",
    "app\\models\\KoreksiUmur": "Age correction repository",
    "app\\models\\KoreksiUmurV2": "Age correction repository V2",
    "app\\models\\KoreksiAmortisasi": "Age correction amortisation repository",
    "app\\library\\kkp\\SaldoPdd": "KKP saldo PDD processor",
    "app\\library\\kkp\\NewSaldoPdd": "New KKP saldo PDD processor",
    "app\\library\\kkp\\Deferred": "KKP deferred processor",
    "app\\library\\kkp\\Amor": "KKP amortisation (period) processor",
    "app\\library\\kkp\\Amortisasi": "KKP amortisation per year / total processor",
    "app\\library\\kkp\\Churn": "KKP churn processor",
    "app\\library\\kkp\\KoreksiUmur": "KKP age correction processor",
    "app\\library\\kkp\\KoreksiUmurV2": "KKP age correction processor V2",
    "app\\library\\jurnal\\SaldoPdd": "Journal saldo PDD processor",
    "app\\library\\jurnal\\Deferred": "Journal deferred processor",
    "app\\library\\jurnal\\Amor": "Journal current amortisation processor",
    "app\\library\\jurnal\\Amortisasi": "Journal amortisation processor",
    "app\\library\\jurnal\\Churn": "Journal churn processor",
    "app\\library\\jurnal\\KoreksiUmur": "Journal age correction processor",
    "app\\library\\Document": "Base spreadsheet document (make())",
    "app\\library\\KKP": "KKP document",
    "app\\library\\KKPDef": "KKP deferred / amortisation document",
    "app\\library\\KKPSaldo": "KKP saldo document",
    "app\\library\\KKPKoreksiUmur": "KKP age correction document",
    "app\\library\\KKPKoreksiUmurV2": "KKP age correction document V2",
    "app\\library\\Jurnal": "Memo journal document",
    "app\\library\\JurnalAmor": "Amortisation memo journal document",
    "app\\library\\JurnalSap": "SAP template journal document",
    "app\\library\\JurnalAmorSap": "SAP amortisation journal document",
    "app\\library\\JurnalKoreksiUmur": "Age correction journal document",
}

SUPPORT = {
    "app\\library\\kkp\\Helpers": "Dependency of the library\\kkp processors (formaterExcelDate)",
    "app\\library\\jurnal\\Helpers": "Dependency of the library\\jurnal processors",
}


def tags_for(fqcn):
    tags = []
    notes = {}
    if fqcn in MAIN:
        tags.append("MAIN")
        notes["MAIN"] = MAIN[fqcn]
    if fqcn in DOWNLOAD:
        tags.append("DOWNLOAD")
        notes["DOWNLOAD"] = DOWNLOAD[fqcn]
    if fqcn in SUPPORT:
        tags.append("SUPPORT")
        notes["SUPPORT"] = SUPPORT[fqcn]
    return tags, notes
