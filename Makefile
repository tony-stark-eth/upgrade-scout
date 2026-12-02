SHELL := /bin/bash
IMAGE := upgrade-scout
UID_GID := $(shell id -u):$(shell id -g)
DEV := docker run --rm --user $(UID_GID) -v $(CURDIR):/app -w /app -e COMPOSER_HOME=/tmp/composer $(IMAGE):base
SANDBOX := docker run --rm --network none --user $(UID_GID) --tmpfs /tmp
FIXTURE := tests/Fixtures/legacy-app

.PHONY: help base image install update fixture test stan ecs ecs-fix rector rector-fix qa e2e scan init lifecycle sh

help: ## Show this help
	@grep -E '^[a-z0-9-]+:.*##' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  %-12s %s\n", $$1, $$2}'

base: ## Build the toolbox image used for development
	docker build --quiet --target base -t $(IMAGE):base .

image: ## Build the runtime image
	docker build --target runtime -t $(IMAGE):latest .

install: base ## Install the dependencies of the scanner and of every tool
	$(DEV) composer install --no-progress
	$(DEV) sh -c 'for tool in tools/*; do composer install --working-dir=$$tool --no-progress || exit 1; done'

update: base ## Update the dependencies of the scanner and of every tool
	$(DEV) composer update --no-progress
	$(DEV) sh -c 'for tool in tools/*; do composer update --working-dir=$$tool --no-progress || exit 1; done'

fixture: base ## Install the dependencies of the legacy fixture project
	$(DEV) composer install --working-dir=$(FIXTURE) --no-scripts --no-plugins --no-progress

test: ## Run the unit tests
	$(DEV) vendor/bin/phpunit

stan: ## Run PHPStan on this repository
	$(DEV) vendor/bin/phpstan analyse --no-progress

ecs: ## Check the coding standard
	$(DEV) vendor/bin/ecs check

ecs-fix: ## Fix the coding standard
	$(DEV) vendor/bin/ecs check --fix

rector: ## Show what Rector would change in this repository
	$(DEV) vendor/bin/rector process --dry-run

rector-fix: ## Apply Rector to this repository
	$(DEV) vendor/bin/rector process

qa: ecs stan rector test ## Run all quality gates

e2e: fixture ## Scan the fixture project in the sandbox, as a user would
	mkdir -p var/e2e
	$(SANDBOX) -v $(CURDIR):/app:ro -v $(CURDIR)/$(FIXTURE):/project:ro -v $(CURDIR)/var/e2e:/out \
		$(IMAGE):base php /app/bin/upgrade-scout scan /project --output=/out
	$(SANDBOX) -v $(CURDIR):/app:ro -v $(CURDIR)/$(FIXTURE):/project:ro -v $(CURDIR)/var/e2e:/out \
		$(IMAGE):base php /app/bin/upgrade-scout init /project --output=/out/kit

# Usage: make scan PROJECT=/path/to/project [OUT=/path/to/report]
OUT ?= $(CURDIR)/var/report
scan: image ## Scan PROJECT read-only without network and write the report to OUT
	@test -n "$(PROJECT)" || (echo "Usage: make scan PROJECT=/path/to/project" && exit 1)
	mkdir -p $(OUT)
	$(SANDBOX) -v $(abspath $(PROJECT)):/project:ro -v $(abspath $(OUT)):/out $(IMAGE):latest scan /project --output=/out

init: image ## Write the two-zone starter kit for PROJECT to OUT/kit
	@test -n "$(PROJECT)" || (echo "Usage: make init PROJECT=/path/to/project" && exit 1)
	mkdir -p $(OUT)/kit
	$(SANDBOX) -v $(abspath $(PROJECT)):/project:ro -v $(abspath $(OUT)):/out $(IMAGE):latest init /project --output=/out/kit

lifecycle: ## Refresh the end-of-life data
	bin/update-lifecycle

sh: ## Open a shell in the toolbox image
	docker run --rm -it --user $(UID_GID) -v $(CURDIR):/app -w /app $(IMAGE):base sh
