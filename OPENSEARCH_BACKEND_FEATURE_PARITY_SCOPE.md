# Search API OpenSearch Backend Feature Parity Scope

## Context

The current `search_api_opensearch` backend supports the core Search API backend flow, basic Views-backed Search API queries, basic Facets integration, More Like This, and spellcheck. A comparison with Drupal's `elasticsearch_connector` showed that the Elasticsearch backend has stronger Views/Facets query handling, highlight support, and additional query operator handling.

This document scopes a contribution plan to improve `search_api_opensearch` rather than trying to run `elasticsearch_connector` against OpenSearch. Patching Elasticsearch Connector for OpenSearch would require replacing the Elastic PHP 8 client, response handling, exceptions, and API assumptions, and would create an unsupported fork. Porting targeted improvements into the OpenSearch backend is the cleaner path.

## Recommended MR Breakdown

### MR 1: Facets and Views integration correctness

**Estimate:** 3–6 dev days

**Goals:**

- Bring OpenSearch facet behavior closer to Elasticsearch Connector and Search API DB behavior.
- Improve correctness for real Views + Facets pages.
- Add integration coverage so regressions are easier to catch.

**Scope:**

- Refactor filter building to distinguish:
  - normal query filters
  - post filters
  - facet-specific post filters
- Replace current broad `global` OR facet aggregation behavior with filtered aggregations that exclude only the relevant facet filter.
- Add support for:
  - `min_count`
  - missing facets
  - consistent facet limits
  - `.keyword` aggregations for fulltext/text fields
  - facet IDs that differ from indexed field IDs
- Fix facet result parsing to use facet field metadata correctly.
- Add/port a functional Views + Facets integration test similar to Elasticsearch Connector's `FacetsIntegrationTest`.

**Likely files:**

- `src/SearchAPI/Query/FilterBuilder.php`
- `src/SearchAPI/Query/FacetParamBuilder.php`
- `src/SearchAPI/Query/FacetResultParser.php`
- `src/SearchAPI/Query/QueryParamBuilder.php`
- tests under `tests/src/Unit/SearchAPI/Query/`
- new or adapted functional test under `tests/src/Functional/`

**Acceptance criteria:**

- Basic facets still work.
- OR facets behave correctly when a facet value is selected.
- Multiple facet selections do not incorrectly remove unrelated filters.
- Text/fulltext facets aggregate on exact keyword values.
- Missing and `min_count` settings are reflected in OpenSearch aggregations.
- A real Views + Facets test verifies render, click-through filtering, and reset behavior.

---

### MR 2: Query operator parity and random sort

**Estimate:** 1–3 dev days

**Scope:**

- Add filter operator support for:
  - `LIKE`
  - `NOT LIKE`
  - `EXACT`
  - `!=` as an alias for `<>`
- Improve range query generation to use OpenSearch-native `gt`, `gte`, `lt`, `lte` syntax.
- Add date epoch handling where needed.
- Add `search_api_random_sort` support:
  - declare the feature in `OpenSearchBackend::getSupportedFeatures()`
  - implement seeded random sorting via OpenSearch `function_score.random_score` where possible

**Likely files:**

- `src/SearchAPI/Query/FilterBuilder.php`
- `src/SearchAPI/Query/QueryParamBuilder.php`
- `src/SearchAPI/Query/QuerySortBuilder.php`
- `src/Plugin/search_api/backend/OpenSearchBackend.php`
- related unit tests

**Acceptance criteria:**

- Query param unit tests cover new operators.
- Random sort produces valid OpenSearch query params.
- Existing sort/filter behavior does not regress.

---

### MR 3: Highlight / excerpt support

**Estimate:** 2–4 dev days

**Scope:**

- Accept a query option for OpenSearch highlight configuration.
- Add a `highlight` clause to the OpenSearch search body when configured.
- Parse hit-level `highlight` response data into result item extra data.
- If needed, add Search API processor/plugin integration so highlighted excerpts are usable in Views/search result rendering.

**Likely files:**

- `src/SearchAPI/Query/QueryParamBuilder.php`
- `src/SearchAPI/Query/QueryResultParser.php`
- optional processor/plugin files for display integration
- related unit and/or functional tests

**Acceptance criteria:**

- Query params include expected OpenSearch highlight configuration.
- Highlight snippets are preserved on result items.
- A documented query option or integration path exists for consumers.

---

### MR 4: Search API Autocomplete support

**Estimate:** 5–10 dev days

**Scope:**

- Declare `search_api_autocomplete` support.
- Implement Search API Autocomplete backend integration.
- Use OpenSearch-native suggestion strategies, likely one or more of:
  - `search_as_you_type`
  - `edge_ngram`
  - `ngram`
  - OpenSearch suggesters where appropriate
- Add backend/search configuration for:
  - suggestion fields
  - suggestion count
  - prefix vs contains matching
  - optional fuzziness
- Return Search API Autocomplete suggestion objects in the expected format.

**Likely files:**

- `src/Plugin/search_api/backend/OpenSearchBackend.php`
- new autocomplete query builder/parser classes
- service definitions in `search_api_opensearch.services.yml`
- tests under unit/kernel/functional suites

**Acceptance criteria:**

- Backend advertises `search_api_autocomplete` only when implementation is available.
- Suggestions work against indexed OpenSearch data.
- Empty input, no matches, multiple fields, and count limits are covered by tests.
- Behavior is documented enough for site builders to configure fields/analyzers correctly.

## Total Estimate

**11–23 dev days** total, depending on test environment friction and how polished autocomplete needs to be.

## Suggested Order

1. Facets + Views integration correctness.
2. Query operator parity + random sort.
3. Highlight support.
4. Autocomplete support.

Facets should be first because they are the highest-value and most clearly backed by existing Elasticsearch Connector code. Autocomplete should be last because it has the most design choices and may need maintainer discussion before implementation.

## External Module vs Core Contribution

An external module could override or decorate OpenSearch services such as:

- `search_api_opensearch.query_filter_builder`
- `search_api_opensearch.facet_builder`
- `search_api_opensearch.facet_result_parser`
- `search_api_opensearch.query_param_builder`

However, this is awkward for long-term maintenance, especially for declared backend features like `search_api_random_sort` and `search_api_autocomplete`, because supported features are hardcoded on the backend plugin.

**Recommendation:** implement as upstreamable patches/MRs to `search_api_opensearch`, or maintain a short-lived fork while preparing those MRs.
