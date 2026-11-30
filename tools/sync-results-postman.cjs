// Refresh Results requests while preserving the importable collection's environment variables and unrelated requests.
const fs = require('node:fs');
const generated = JSON.parse(fs.readFileSync('public/docs/collection.json', 'utf8'));
const targetPath = 'postman/Dialog_API_Collection.postman_collection.json';
const target = JSON.parse(fs.readFileSync(targetPath, 'utf8'));
const leaves = items => items.flatMap(item => item.item ? leaves(item.item) : [item]);
const pathOf = item => item.request.url.path;
const relevant = item => /\/results\//.test(pathOf(item)) || /\/surveys\/:survey_id\/participations/.test(pathOf(item)) || /\/pages\/:page_id\/display$/.test(pathOf(item));
const variables = { organization_id: 'organizationId', survey_id: 'surveyId', participation_id: 'participationId', page_id: 'pageId', question_id: 'questionId' };
const updated = new Map();
for (const original of leaves(generated.item).filter(relevant)) {
  const item = structuredClone(original);
  const request = item.request;
  delete request.auth; // Inherit the existing collection's Bearer {{token}} configuration.
  request.header = request.header.filter(header => header.key.toLowerCase() !== 'authorization');
  for (const parameter of request.url.variable || []) {
    if (variables[parameter.key]) parameter.value = '{{' + variables[parameter.key] + '}}';
  }
  for (const query of request.url.query || []) query.disabled = true;
  const path = pathOf(item);
  if (/\/results\/questions\//.test(path) && !path.includes('/surveys/')) {
    const survey = request.url.query.find(query => query.key === 'survey_id');
    survey.value = '{{surveyId}}';
    survey.disabled = false;
  }
  const active = (request.url.query || []).filter(query => !query.disabled);
  request.url.raw = '{{baseUrl}}/' + path + (active.length ? '?' + active.map(query => query.key + '=' + query.value).join('&') : '');
  if (path.endsWith('/display')) request.body.raw = '{"question_ids":[{{questionId}}]}';
  updated.set(request.method + ':' + path, item);
}

function replace(items) {
  return items.map(item => {
    if (item.item) return { ...item, item: replace(item.item) };
    const key = item.request.method + ':' + pathOf(item);
    if (!updated.has(key)) return item;
    const replacement = updated.get(key);
    updated.delete(key);
    return replacement;
  });
}
target.item = replace(target.item);
const business = target.item.find(item => item.name === 'Business');
const respondent = target.item.find(item => item.name === 'Respondent');
if (!business || !respondent) throw new Error('Expected existing Business and Respondent folders.');
const newBusiness = [...updated.values()].filter(item => pathOf(item).includes('/business/'));
if (newBusiness.length) business.item.push({ name: 'Results expansion', item: newBusiness });
const newRespondent = [...updated.values()].filter(item => pathOf(item).includes('/respondent/'));
if (newRespondent.length) respondent.item.push({ name: 'Results analytics capture', item: newRespondent });
const note = '\n\nResults expansion 2026-11-30: docs/API-RESULTS.md. New organization Results endpoints support optional survey selection; only question analysis enables survey_id by default. Optional filters are disabled until selected. Results rows/CSV exclude account identifiers. Display acknowledgement requires the respondent token and actual rendered current-page questionId.';
if (!target.info.description.includes('Results expansion 2026-11-30:')) target.info.description += note;
fs.writeFileSync(targetPath, JSON.stringify(target, null, 4) + '\n');
process.stdout.write('Updated Results and display-acknowledgement Postman requests.\n');
