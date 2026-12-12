# Music Database

Drupal-vefur fyrir plötur, lög og listamenn. Einingin **Music Search** sækir gögn frá Spotify og Discogs og flytur valin gildi inn í Drupal.

## Keyra vefinn með DDEV

Opnið Docker og keyrið skipanirnar úr rót geymslunnar. Innflutningur gagnagrunnsins er ætlaður fyrir nýtt staðbundið eintak, þar sem hann kemur í stað gagnagrunnsins sem er fyrir.

```bash
ddev start
ddev composer install
ddev import-db --file=database/music-database.sql.gz
ddev drush en key musicsearch -y
ddev drush cr
ddev launch
```

Afþjappið skránum sem fylgja verkefnaskilunum og setjið þær beint í `web/sites/default/files/` svo myndirnar birtist.

Til að skrá sig inn sem stjórnandi á staðbundnu eintaki má fá einnota hlekk með `ddev drush uli --uid=2`. [DDEV leiðbeiningar um innflutning gagnagrunns](https://docs.ddev.com/en/stable/users/usage/database-management/)

## Nota Music Search

Opnið **Import music** í aðalvalmyndinni. Aðgangsgildi Spotify og Discogs eru afhent sérstaklega. [Notendahandbók Music Search](web/modules/custom/musicsearch/README.md) útskýrir hvernig þau eru stillt og hvernig gögn eru yfirfarin og vistuð.
