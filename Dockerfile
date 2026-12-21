# https://github.com/ipeos-and-co/docker-spip/tree/master
FROM php:8.4-apache-trixie AS base
LABEL org.opencontainers.image.title="SPIP"
LABEL org.opencontainers.image.description="SPIP 4.4 CMS on PHP 8.4 / Apache"
LABEL org.opencontainers.image.source="https://github.com/ccnum/ccn"
LABEL org.opencontainers.image.licenses="GPL-3.0-only"
LABEL org.opencontainers.image.version="4.4.34"
ENV SPIP_VERSION=4.4
ENV SPIP_PACKAGE=4.4.34
ENV SPIP_PACKAGE_SHA256=d0640cad1f6d8f1d75c7939ca1ae5b528350037eb55cf3be3b7805ff8ca3e537

RUN set -eux; \
	apt-get update; \
	apt-get install -y --no-install-recommends \
	ghostscript \
	netcat-traditional \
	; \
	rm -rf /var/lib/apt/lists/*;

# PIE (PHP Installer for Extensions), remplaçant de PECL (déprécié, et
# pecl.php.net renvoyait des 504 au build) : installe imagick/apcu depuis
# Packagist/GitHub.
COPY --from=ghcr.io/php/pie:1.5.1-bin /pie /usr/bin/pie

# Secret optionnel github_token : PIE télécharge les sources via l'API GitHub,
# limitée à 60 requêtes/h par IP sans authentification (IP partagées des
# runners GitHub Actions).
RUN --mount=type=secret,id=github_token \
	set -eux; \
	\
	if [ -s /run/secrets/github_token ]; then export GITHUB_TOKEN="$(cat /run/secrets/github_token)"; fi; \
	\
	savedAptMark="$(apt-mark showmanual)"; \
	\
	apt-get update; \
	apt-get install -y --no-install-recommends \
	libxml2-dev \
	libssl-dev \
	libavif-dev \
	libfreetype6-dev \
	libjpeg-dev \
	libjpeg62-turbo-dev \
	libpng-dev \
	libzip-dev \
	sqlite3 \
	libsqlite3-dev \
	zlib1g-dev \
	libsodium-dev \
	netpbm \
	imagemagick \
	libldap2-dev \
	libicu-dev \
	libmagickwand-dev \
	libwebp-dev; \
	\
	docker-php-ext-configure gd --with-avif --with-freetype --with-jpeg --with-webp; \
	\
	docker-php-ext-install -j$(nproc) \
	gd \
	xml \
	exif \
	bcmath \
	mysqli \
	pdo \
	pdo_sqlite \
	sodium \
	zip \
	opcache; \
	\
	docker-php-ext-configure ldap --with-libdir=lib/x86_64-linux-gnu/ && \
	docker-php-ext-install ldap; \
	\
	pie install imagick/imagick:3.8.1; \
	pie install apcu/apcu:5.1.28; \
	rm -rf /root/.pie; \
	out="$(php -r 'exit(0);')"; \
	[ -z "$out" ]; \
	err="$(php -r 'exit(0);' 3>&1 1>&2 2>&3)"; \
	[ -z "$err" ]; \
	\
	extDir="$(php -r 'echo ini_get("extension_dir");')"; \
	[ -d "$extDir" ]; \
	# reset apt-mark's "manual" list so that "purge --auto-remove" will remove all build dependencies
	apt-mark auto '.*' > /dev/null; \
	apt-mark manual netpbm imagemagick $savedAptMark; \
	ldd "$extDir"/*.so \
	| awk '/=>/ { so = $(NF-1); if (index(so, "/usr/local/") == 1) { next }; gsub("^/(usr/)?", "", so); printf "*%s\n", so }' \
	| sort -u \
	| xargs -r dpkg-query --search \
	| cut -d: -f1 \
	| sort -u \
	| xargs -rt apt-mark manual; \
	\
	apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false; \
	rm -rf /var/lib/apt/lists/*; \
	\
	! { ldd "$extDir"/*.so | grep 'not found'; }; \
	# check for output like "PHP Warning:  PHP Startup: Unable to load dynamic library 'foo' (tried: ...)
	err="$(php --version 3>&1 1>&2 2>&3)"; \
	[ -z "$err" ]

# set recommended PHP.ini settings
# see https://secure.php.net/manual/en/opcache.installation.php
RUN { \
	echo 'opcache.enable_cli=1'; \
	echo 'opcache.memory_consumption=128'; \
	echo 'opcache.interned_strings_buffer=8'; \
	echo 'opcache.max_accelerated_files=10000'; \
	echo 'opcache.revalidate_freq=2'; \
	echo 'opcache.validate_timestamps=1'; \
	echo 'opcache.dups_fix=0'; \
	echo 'opcache.fast_shutdown=1'; \
	} > /usr/local/etc/php/conf.d/opcache-recommended.ini

RUN { \
	# https://www.php.net/manual/en/errorfunc.constants.php
	echo 'error_reporting = E_ERROR | E_WARNING | E_PARSE | E_CORE_ERROR | E_CORE_WARNING | E_COMPILE_ERROR | E_COMPILE_WARNING | E_RECOVERABLE_ERROR'; \
	echo 'display_errors = Off'; \
	echo 'display_startup_errors = Off'; \
	echo 'log_errors = On'; \
	echo 'error_log = /dev/stderr'; \
	echo 'log_errors_max_len = 1024'; \
	echo 'ignore_repeated_errors = On'; \
	echo 'ignore_repeated_source = Off'; \
	echo 'html_errors = Off'; \
	} > /usr/local/etc/php/conf.d/error-logging.ini

# mesure préventive (CVE-2026-109618 / CVE-2026-109619) : fonctionnalité non utilisée par SPIP
RUN echo 'session.upload_progress.enabled = Off' > /usr/local/etc/php/conf.d/security.ini

RUN set -eux; \
	a2enmod rewrite expires headers; \
	{ \
	echo 'ServerSignature Off'; \
	echo 'ServerTokens Prod'; \
	echo 'Header unset Composed-By'; \
	echo 'Header unset X-Powered-By'; \
	# En-têtes de sécurité (audit 2026-10). Ici plutôt que dans htaccess.txt :
	# le .htaccess d'un volume déjà déployé n'est jamais recopié. Pas de CSP
	# stricte (trop de <script>/onclick inline dans les squelettes).
	echo 'Header always set X-Content-Type-Options "nosniff"'; \
	echo 'Header always set X-Frame-Options "SAMEORIGIN"'; \
	echo 'Header always set Referrer-Policy "strict-origin-when-cross-origin"'; \
	} > /etc/apache2/conf-enabled/spip_headers.conf; \
	# https://httpd.apache.org/docs/2.4/mod/mod_remoteip.html
	a2enmod remoteip; \
	{ \
	echo 'RemoteIPHeader X-Forwarded-For'; \
	# these IP ranges are reserved for "private" use and should thus *usually* be safe inside Docker
	echo 'RemoteIPInternalProxy 10.0.0.0/8'; \
	echo 'RemoteIPInternalProxy 172.16.0.0/12'; \
	echo 'RemoteIPInternalProxy 192.168.0.0/16'; \
	echo 'RemoteIPInternalProxy 169.254.0.0/16'; \
	echo 'RemoteIPInternalProxy 127.0.0.0/8'; \
	} > /etc/apache2/conf-available/remoteip.conf; \
	a2enconf remoteip; \
	# (replace all instances of "%h" with "%a" in LogFormat)
	find /etc/apache2 -type f -name '*.conf' -exec sed -ri 's/([[:space:]]*LogFormat[[:space:]]+"[^"]*)%h([^"]*")/\1%a\2/g' '{}' +

# Install SPIP-Cli
# spip-cli est désormais EMBARQUÉ dans le dépôt (dossier ./spip-cli) et copié ici,
# au lieu d'être cloné depuis git.spip.net à chaque build.
COPY spip-cli/ /opt/spip-cli/

RUN set -eux; \
	cd /opt; \
	EXPECTED_CHECKSUM="$(curl -fsSL https://composer.github.io/installer.sig)"; \
	curl -fsSL -o composer-setup.php https://getcomposer.org/installer; \
	echo "$EXPECTED_CHECKSUM *composer-setup.php" | sha384sum -c -; \
	php composer-setup.php --install-dir=/opt; \
	rm composer-setup.php; \
	fetchDeps="git unzip"; \
	apt-get update; \
	apt-get install -y --no-install-recommends $fetchDeps; \
	\
	# liens + droits d'exécution sur les binaires spip-cli (au cas où le bit +x serait perdu)
	chmod +x /opt/spip-cli/bin/spip /opt/spip-cli/bin/spipmu; \
	ln -s /opt/spip-cli/bin/spip   /usr/local/bin/spip; \
	ln -s /opt/spip-cli/bin/spipmu /usr/local/bin/spipmu; \
	cd /opt/spip-cli && /opt/composer.phar install --no-interaction --no-progress; \
	rm /opt/composer.phar; \
	\
	# Archive SPIP, vérifiée par sha256. files.spip.net a déjà répondu aux serveurs de
	# GitHub par un autre fichier en 200 (que --retry ne rattrape pas) : si l'empreinte
	# ne correspond pas, on prend la copie jointe à la release spip-<version> du dépôt.
	for url in \
		"https://files.spip.net/spip/archives/spip-v${SPIP_PACKAGE}.zip" \
		"https://github.com/ccnum/ccn/releases/download/spip-${SPIP_PACKAGE}/spip-v${SPIP_PACKAGE}.zip" \
	; do \
		if curl -fSL --retry 3 -o /tmp/spip.zip "$url" \
			&& echo "${SPIP_PACKAGE_SHA256} */tmp/spip.zip" | sha256sum -c -; then break; fi; \
		rm -f /tmp/spip.zip; \
	done; \
	test -f /tmp/spip.zip; \
	# Le code est installé directement dans /var/www/html, dans une couche de
	# l'image partagée par tous les conteneurs (pas de VOLUME : chaque conteneur
	# en recevait sinon une copie complète dans un volume anonyme, ~20 000
	# fichiers par site, jusqu'à épuiser les inodes du serveur). Seuls IMG/,
	# config/ et tmp/log/ sont à persister (bind mounts côté déploiement) ; le
	# reste de tmp/ et local/ (cache, sessions, vignettes) se régénère. Ne pas
	# persister tmp/ entier : perdre les sessions au déploiement force chacun à se
	# reconnecter, donc à recalculer son rôle avec le nouveau code.
	unzip -q /tmp/spip.zip -d /var/www/html; \
	rm /tmp/spip.zip; \
	cd /var/www/html; \
	mkdir -p plugins/auto lib squelettes tmp/dump tmp/log tmp/upload local IMG config; \
	chown -R www-data:www-data /var/www/html; \
	# config/ de l'archive (ecran_securite.php, config/spip/ du noyau) : masqué
	# par le bind mount de config/, recopié dedans par docker-entrypoint.sh.
	mkdir -p /usr/local/lib/ccn; \
	cp -a config /usr/local/lib/ccn/config-dist; \
	\
	apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false $fetchDeps; \
	rm -rf /tmp/*; \
	rm -rf /var/lib/apt/lists/*

# SPIP
ENV SPIP_AUTO_INSTALL=0
ENV SPIP_DB_SERVER=mysql
ENV SPIP_DB_HOST=mysql
ENV SPIP_DB_PORT=3306
ENV SPIP_DB_LOGIN=spip
ENV SPIP_DB_PASS=spip
ENV SPIP_DB_NAME=spip
ENV SPIP_DB_PREFIX=spip
ENV SPIP_ADMIN_NAME=Admin
ENV SPIP_ADMIN_LOGIN=admin
ENV SPIP_ADMIN_EMAIL=admin@spip
ENV SPIP_ADMIN_PASS=adminadmin
ENV SPIP_SITE_ADDRESS=http://localhost
ENV SPIP_VERSION_SITE=thematique
ENV PROJET=laclasse

# PHP
ENV PHP_MAX_EXECUTION_TIME=120
ENV PHP_MEMORY_LIMIT=512M
# Limite PHP volontairement large : les vidéos MP4 (poussées vers Vimeo)
# ne doivent pas être bridées ici. La limite de 100 Mo pour les autres
# documents est appliquée au niveau applicatif (ccn_formulaire_verifier).
ENV PHP_POST_MAX_SIZE=5G
ENV PHP_UPLOAD_MAX_FILESIZE=5G
ENV PHP_TIMEZONE=Europe/Paris

# Apache
ENV APACHE_PORT=80

EXPOSE ${APACHE_PORT}

COPY --chown=www-data:www-data ./plugins /var/www/html/plugins/
# .htaccess du dépôt (règles favicon, cache des JS thematique...)
COPY --chown=www-data:www-data ./htaccess.txt /var/www/html/.htaccess
# Empreinte des plugins de l'image : docker-entrypoint.sh vide tmp/cache quand
# elle change, au cas où tmp/ serait persisté d'une image à l'autre.
RUN cd /var/www/html/plugins && find . -type f -print0 | sort -z | xargs -0 sha256sum | sha256sum | cut -d ' ' -f 1 > /usr/local/lib/ccn/empreinte-plugins
# Restauration / complétion des clés secrètes au démarrage (cf docker-entrypoint.sh)
COPY ./docker/ccn_cles.php /usr/local/lib/ccn/ccn_cles.php
COPY --chmod=0755 ./docker-entrypoint.sh /

ENTRYPOINT ["/docker-entrypoint.sh"]

CMD ["apache2-foreground"]

# Healthcheck
HEALTHCHECK --interval=30s --timeout=10s --start-period=5s --retries=7 \
	CMD curl -fsS http://localhost/ || exit 1