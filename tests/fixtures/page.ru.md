---
layout: home
hero:
  name: Магазин
  tagline: "Продавайте то, что делаете: это просто"
  actions:
    - theme: brand
      text: Начать
      link: /ru/guide/
features:
  - title: Быстро
    details: Страницы открываются сразу
machineTranslated: true
---
# Начало работы {#getting-started}

Установите пакет командой `composer require shop/shop` и сначала прочтите [руководство](/ru/guide/setup).\
Вторая строка, после переноса.

## Настройка {#setup}

- Скопируйте `.env.example` в `.env`.
- Задайте ключ: он попадает в `SHOP_KEY`.
  1. Вложенный шаг
- [x] Готово

> [!WARNING]
> Keep the key
> out of the repository.

::: tip Полезно знать
Запустите дважды.
:::

| Параметр | Что делает |
| ------ | ------------ |
| `--dry` | Ничего не пишет \| показывает план |

```php
// Copy this
$shop = new Shop();
```

<div class="note">
Not a text to translate.
</div>

## Настройка {#setup-1}

---

[guide]: /ru/guide/
