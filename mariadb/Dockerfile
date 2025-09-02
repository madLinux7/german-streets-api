FROM mariadb:lts

# Copy the custom configuration file
COPY mariadb.cnf /etc/mysql/conf.d/custom.cnf

# Copy the database initialization scripts
COPY init.sql /docker-entrypoint-initdb.d/01-init.sql
COPY setup-users.sql /docker-entrypoint-initdb.d/02-setup-users.sql
