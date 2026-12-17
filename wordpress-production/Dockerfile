# syntax=docker/dockerfile:1

FROM wordpress:cli@sha256:2b5e9d4d3e51909dca1aaa4732e9f5e5bf0377c2114dbd8ff39f060bff202586 AS wpcli

FROM wordpress:php8.3-apache@sha256:b2d7e3153c8a96f90305a3102fb6439335237fb1a9655b617d15c5168ce2f7a3

# Install vendor security updates that are newer than the pinned base image.
# hadolint ignore=DL3008
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libaom3 \
        libde265-0 \
        libheif1 \
        libheif-plugin-aomenc \
        libheif-plugin-dav1d \
        libheif-plugin-libde265 \
        libheif-plugin-x265 \
        linux-libc-dev \
    && rm -rf /var/lib/apt/lists/*

COPY --from=wpcli /usr/local/bin/wp /usr/local/bin/wp

COPY --chown=www-data:www-data wordpress-plugin/ehrman-blog-discovery/ \
    /opt/ehrman-code/plugins/ehrman-blog-discovery/
COPY --chown=www-data:www-data wordpress-demo-plugins/ehrman-reviewer-tools/ \
    /opt/ehrman-code/plugins/ehrman-reviewer-tools/
COPY --chown=www-data:www-data wordpress-theme/ehrman-discovery-demo/ \
    /opt/ehrman-code/themes/ehrman-discovery-demo/

RUN mkdir -p /opt/ehrman-import
COPY --chown=www-data:www-data data/index/ehrman_post_search_index.json \
    data/index/ehrman_post_topics.json \
    data/index/ehrman_post_categories.json \
    data/index/ehrman_post_subject_areas.json \
    data/index/ehrman_post_embeddings.jsonl.gz \
    /opt/ehrman-import/

RUN mkdir -p /opt/ehrman-tests
COPY --chown=www-data:www-data wordpress-production/tests/plugin-regression-tests.php \
    /opt/ehrman-tests/plugin-regression-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-ingestion-publishing-tests.php \
    /opt/ehrman-tests/post-ingestion-publishing-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-publisher-tests.php \
    /opt/ehrman-tests/post-publisher-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-proofreading-tests.php \
    /opt/ehrman-tests/post-proofreading-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-publisher-audience-tests.php \
    /opt/ehrman-tests/post-publisher-audience-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-public-preview-tests.php \
    /opt/ehrman-tests/post-public-preview-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-video-tests.php \
    /opt/ehrman-tests/post-video-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-metadata-text-tests.php \
    /opt/ehrman-tests/post-metadata-text-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/api-settings-tests.php \
    /opt/ehrman-tests/api-settings-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/semantic-ranking-tests.php \
    /opt/ehrman-tests/semantic-ranking-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/search-suggestion-count-tests.php \
    /opt/ehrman-tests/search-suggestion-count-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-ingestion-editor-tests.php \
    /opt/ehrman-tests/post-ingestion-editor-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-ingestion-editor-review-tests.php \
    /opt/ehrman-tests/post-ingestion-editor-review-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-ingestion-revision-tests.php \
    /opt/ehrman-tests/post-ingestion-revision-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-ingestion-vocabulary-tests.php \
    /opt/ehrman-tests/post-ingestion-vocabulary-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/topic-organization-tests.php \
    /opt/ehrman-tests/topic-organization-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/subject-area-organization-tests.php \
    /opt/ehrman-tests/subject-area-organization-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/category-organization-tests.php \
    /opt/ehrman-tests/category-organization-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/organization-description-tests.php \
    /opt/ehrman-tests/organization-description-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/organization-export-tests.php \
    /opt/ehrman-tests/organization-export-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/organization-deletion-tests.php \
    /opt/ehrman-tests/organization-deletion-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-ingestion-lifecycle-tests.php \
    /opt/ehrman-tests/post-ingestion-lifecycle-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-ingestion-automation-tests.php \
    /opt/ehrman-tests/post-ingestion-automation-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-publishing-flow.php \
    /opt/ehrman-tests/post-publishing-flow.php
COPY --chown=www-data:www-data wordpress-production/tests/ask-ai-cleanup-tests.php \
    /opt/ehrman-tests/ask-ai-cleanup-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/api-failure-fixtures.php \
    /opt/ehrman-tests/api-failure-fixtures.php
COPY --chown=www-data:www-data wordpress-production/tests/analytics-dashboard-tests.php \
    /opt/ehrman-tests/analytics-dashboard-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/metadata-cost-tests.php \
    /opt/ehrman-tests/metadata-cost-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-ingestion-page-tests.php \
    /opt/ehrman-tests/post-ingestion-page-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-ingestion-worklist-tests.php \
    /opt/ehrman-tests/post-ingestion-worklist-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/search-page-tests.php \
    /opt/ehrman-tests/search-page-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/browse-retirement-tests.php \
    /opt/ehrman-tests/browse-retirement-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/post-linking-tests.php \
    /opt/ehrman-tests/post-linking-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/ask-ai-naming-tests.php \
    /opt/ehrman-tests/ask-ai-naming-tests.php
COPY --chown=www-data:www-data wordpress-production/tests/reviewer-tools-tests.php \
    /opt/ehrman-tests/reviewer-tools-tests.php

COPY --chown=www-data:www-data wordpress-production/healthz.html /opt/ehrman-code/healthz
COPY wordpress-production/initialize-wordpress.sh /usr/local/bin/initialize-ehrman-wordpress
COPY wordpress-production/runtime-entrypoint.sh /usr/local/bin/ehrman-wordpress-entrypoint

RUN chmod 0755 /usr/local/bin/initialize-ehrman-wordpress /usr/local/bin/ehrman-wordpress-entrypoint \
    && a2enmod rewrite headers expires

ENTRYPOINT ["ehrman-wordpress-entrypoint"]
CMD ["apache2-foreground"]

# Runtime PORT expansion requires the shell form.
# hadolint ignore=DL3025
HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD curl --fail --silent --show-error "http://127.0.0.1:${PORT:-80}/healthz" > /dev/null || exit 1
