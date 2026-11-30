# Results geographic catalogue

Source: [OCHA COD-AB — Uzbekistan administrative boundaries, via HDX](https://data.humdata.org/dataset/cod-ab-uzb). Retrieved 2026-11-30. The source describes 14 first-level and 199 second-level areas, with the most recent accuracy review in January 2024; the underlying files are named `2018b`. This is a pinned source snapshot, not a claim of independently verified present-day administrative completeness.

Attribution: OCHA; vetted by Information Technology Outreach Services (ITOS) with funding from USAID; via Humanitarian Data Exchange. License: [CC BY 3.0 IGO](https://creativecommons.org/licenses/by/3.0/igo/legalcode). Preserve attribution with map display and downstream redistribution. HDX notes caveats concerning feature name translations.

Pinned resources:

- ADM1: https://data.humdata.org/dataset/66f56d39-3f19-4798-a0df-a0ed9a4836ea/resource/6a44247a-f4f5-421d-803a-893ecaf201e2/download/uzb_admbnda_adm1_2018b.zip
- ADM2: https://data.humdata.org/dataset/66f56d39-3f19-4798-a0df-a0ed9a4836ea/resource/b9d8c3e7-b261-46a0-8ffc-b1c822c984c3/download/uzb_admbnda_adm2_2018b.zip

The catalogue uses the source's Uzbek name/type fields and PCODE parent references. Display labels expand city abbreviations to `shahri`, normalize district types to `tumani`, and use the canonical `Qoraqalpog‘iston Respublikasi` label for source code UZ35; the original name/type are retained in `areas.json`. It does not match areas by approximate names, spatial guesses or random points. GeoJSON coordinates are copied from the WGS84 source shapefiles; ring orientation is converted to GeoJSON convention. Multipart outer rings remain separate polygons. Feature IDs equal catalogue codes, while database primary keys remain BIGINT.

Reproduce: download/extract the resources into `adm1` and `adm2` subdirectories of a temporary folder, then run `node tools/build-results-geography.cjs <folder>`. Geometry SHA-256 values are recorded in `areas.json`. Raw source archives are not required at runtime.

Load the catalogue with `php artisan results:import-areas`. This is an explicit deployment/data step; the application does not automatically seed live databases or overwrite survey answers. The importer updates names/geometry/source by stable code and rejects attempts to reparent referenced area identities. Missing source geometry stays a supported API state when adding catalogue entries from other sources later.
