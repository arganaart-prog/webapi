# Supervisor queue worker

The Supervisor program is configured for the CloudPanel site at
`/home/floragate-wa/htdocs/wa.floragate.web.id` and runs as `floragate-wa`.
Check the site's owner and PHP CLI path before installing it:

```bash
stat -c '%U' /home/floragate-wa/htdocs/wa.floragate.web.id
command -v php
```

If either value differs, update `user`, `directory`, `command`, and the log path
in `floragate-queue.conf` before copying it to the server.

Install Supervisor and enable its service:

```bash
apt update
apt install -y supervisor
systemctl enable --now supervisor
```

Stop manually started Laravel workers before starting the managed worker. From
the application directory, request a graceful queue restart, then wait until
the old `queue:work` processes have exited:

```bash
cd /home/floragate-wa/htdocs/wa.floragate.web.id
php artisan queue:restart
ps -ef | grep '[q]ueue:work'
```

Copy the configuration from the deployed repository and register the program:

```bash
cp deploy/supervisor/floragate-queue.conf /etc/supervisor/conf.d/floragate-queue.conf
supervisorctl reread
supervisorctl update
supervisorctl status floragate-queue
```

The worker processes the database `default` queue, restarts after failures or
its one-hour maximum runtime, and writes its output to
`storage/logs/queue-worker.log`. After future code deployments, run
`php artisan queue:restart`; Supervisor will start the worker again.
