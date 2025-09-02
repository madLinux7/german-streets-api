FROM nginx:alpine

# Copy custom nginx configuration
COPY nginx/default.conf /etc/nginx/conf.d/default.conf

# Copy application files
COPY app/ /var/www/html/

# Ensure proper permissions
RUN chmod 644 /etc/nginx/conf.d/default.conf
RUN chown -R nginx:nginx /var/www/html