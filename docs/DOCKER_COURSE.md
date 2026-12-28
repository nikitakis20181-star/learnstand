# Мини-курс по Docker на проекте LearnStand

Пять уроков по 15-20 минут. Нужен Docker Desktop и терминал в папке `stand`.
Чтобы не писать длинную команду, ниже `dc` означает `docker compose --env-file settings.env`.
В Linux и macOS: `alias dc='docker compose --env-file settings.env'`.
В PowerShell: `function dc { docker compose --env-file settings.env @args }`.

## Урок 1. Образ и контейнер

Образ это шаблон, контейнер это запущенная копия. Из одного образа можно запустить много контейнеров.

```sh
docker run --rm hello-world     # скачать образ, запустить, удалить контейнер
docker run --rm -it alpine sh   # маленький Linux внутри; выйти: exit
docker images                   # какие образы скачаны
```

**Задание.** В alpine создайте файл (`touch a.txt`), выйдите и запустите контейнер снова. Есть ли файл?
<details><summary>Ответ</summary>Нет: новый контейнер начинается с чистого образа.</details>

## Урок 2. Compose: несколько контейнеров

Откройте `docker-compose.yml`. Там три сервиса: `postgres`, `mailpit`, `platform`.

```sh
dc up -d        # запустить всё в фоне
dc ps           # что работает
dc logs -f platform   # журнал; выйти: Ctrl+C
```

**Задание.** Почему `platform` стартует позже базы?
<details><summary>Ответ</summary>В `depends_on` стоит условие `service_healthy`: ждём, пока база пройдёт проверку.</details>

## Урок 3. Порты и сеть

`"127.0.0.1:8080:8080"` значит: порт компьютера слева, порт контейнера справа. Адрес 127.0.0.1 не пускает других из сети.
Внутри Compose контейнеры находят друг друга по именам сервисов.

```sh
dc exec platform sh -c 'getent hosts postgres mailpit'   # адреса соседей
```

**Задание.** Поставьте `PORT=8090` в `settings.env`, выполните `dc up -d`. Что изменилось?
<details><summary>Ответ</summary>Сайт открывается на 8090. Порт внутри контейнера остался 8080. Потом верните 8080.</details>

## Урок 4. Тома: где живут данные

```sh
docker volume ls          # тома проекта начинаются с learnstand_
dc down                   # контейнеры удалены, тома остались
dc up -d                  # курсы на месте
```

`dc down -v` удаляет и тома, то есть все данные. Используйте только если хотите начать заново.

**Задание.** Что переживёт `down`: курс или файл в `/tmp` контейнера?
<details><summary>Ответ</summary>Курс (он в томе базы). `/tmp` пропадёт вместе с контейнером.</details>

## Урок 5. Заглянуть внутрь и починить

```sh
dc exec platform sh                                        # консоль сайта
dc exec postgres psql -U learnstand -d learnstand -c 'select shortname from mdl_course'
dc restart platform
docker stats --no-stream                                   # память и процессор
```

Порядок поиска неисправности: `dc ps`, затем `dc logs` нужного сервиса, затем проверка порта и тома.

| Симптом | Что проверить |
| --- | --- |
| `Cannot connect to the Docker daemon` | запущен ли Docker Desktop |
| `port is already allocated` | порт занят: поменять в `settings.env` |
| сайт долго не открывается | первый запуск: смотрите `dc logs -f platform` |

## Проверьте себя

1. Чем образ отличается от контейнера?
2. Почему в настройках почты указано `mailpit`, а не `localhost`?
3. Что сделает `down -v`?

<details><summary>Ответы</summary>

1. Образ это шаблон, контейнер это запущенный экземпляр.
2. `localhost` внутри контейнера означает сам этот контейнер.
3. Удалит контейнеры и тома вместе с данными.
</details>
