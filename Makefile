DOCKER_COMPOSE?=docker compose
EXEC?=docker exec -it nginx

build:
	mkdir -p php/config
	$(DOCKER_COMPOSE) pull --ignore-pull-failures
	$(DOCKER_COMPOSE) build --force-rm --pull

up:
	$(DOCKER_COMPOSE) up -d --remove-orphans

stop:
	$(DOCKER_COMPOSE) stop

start: build up

remove:
	$(DOCKER_COMPOSE) kill
	$(DOCKER_COMPOSE) rm -v --force

reset: remove start

restart: stop start

bash:
	$(EXEC) bash