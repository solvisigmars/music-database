# Music Search

Music Search er Drupal-eining sem sækir upplýsingar um plötur, lög og listamenn frá Spotify og Discogs. Ritstjóri velur hvaða gögn á að flytja inn, yfirfer þau og vistar nýja færslu í Drupal.

## Uppsetning með DDEV

Fylgið [uppsetningarleiðbeiningunum í rót geymslunnar](../../../../README.md) til að ræsa verkefnið, setja inn gagnagrunn og koma myndunum fyrir. Skráið ykkur inn með stjórnandaaðgangi til að stilla þjónusturnar.

## Stilla Spotify og Discogs

Fáið aðgangsgildin afhent sérstaklega á öruggan hátt. Geymið raunveruleg aðgangsgildi utan Git og hreinsið Spotify-stillingarnar úr gagnagrunnsafriti sem á að deila.

### Spotify

1. Opnið **Spotify Settings** á `/spotify/settings`.
2. Setjið **Client ID** og **Client Secret** úr sama Spotify Developer appi í samsvarandi reiti.
3. Smellið á **Save configuration**. Einingin sækir aðgangstákn sjálf þegar leit er gerð.

### Discogs

1. Búið til `private/discogs-token.txt` í rót geymslunnar, utan `web/`, og setjið Discogs **Personal access token** eitt og sér í skrána. Git hunsar möppuna `private/`.
2. Opnið **Configuration → System → Keys** (`/admin/config/system/keys`) og veljið **Add key**.
3. Nefnið lykilinn **Discogs API token** með auðkenninu `discogs_api_token`. Veljið **Authentication** sem **Key type** og **File** sem **Key provider**.
4. Setjið `/var/www/html/private/discogs-token.txt` í **File location**, hakið við **Strip trailing line breaks** og vistið lykilinn.
5. Opnið `/music-search/discogs`, veljið lykilinn í **Discogs API token** og smellið á **Save configuration**.

## Leita og flytja inn

1. Veljið **Import music** í aðalvalmyndinni eða opnið `/music-search`. Notið aðgang sem má búa til efni af þeirri tegund sem á að flytja inn.
2. Sláið inn nafn og veljið **Album**, **Song** eða **Artist**. Smellið á **Search**. Til að prófa innflutning á plötu má leita að `Master of Puppets` með **Album** valið.
3. Veljið niðurstöðu og smellið á **View Spotify details** eða **View Discogs details**. Notið **Spotify** og **Discogs** hnappana til að skipta á milli veitna.
4. Hakið við gildin sem á að flytja inn. Til dæmis má velja titil og lagalista úr Spotify og tegund úr Discogs ef þau gildi eru í niðurstöðunum. Ef sami reitur er valinn hjá báðum veitum notar forskoðunin gildið frá Discogs.
5. Smellið á **Review import** til að sjá gildin saman. Ef þið breytið valinu þarf að yfirfara það aftur.
6. Smellið á **Continue** til að opna venjulegt efnisform Drupal með völdum gildum. Fyllið út þá skyldureiti sem eftir eru og smellið á **Save**.

Kóðinn athugar einnig heimild til að búa til plötu áður en hann birtir **Continue**. Ef ritstjóri fær hnappinn ekki þrátt fyrir að hafa yfirfarið gildin þarf að athuga þá heimild auk heimildar fyrir valda efnisgerð.

## Nota eininguna á öðrum Drupal-vef

Afritið `web/modules/custom/musicsearch/` með báðum undireiningunum. Setjið Drupal Key upp með `composer require drupal/key`, virkið **Music Search** og stillið aðgang að veitunum. Einingin notar efnisgerðir og reiti vefsins. Sýnigagnagrunnurinn í geymslunni inniheldur uppsetninguna sem verkefnið byggir á.

| Efnisgerð | Reitir sem einingin fyllir út þegar þeir eru til |
| --- | --- |
| Plata (`album`) | `field_publishing_year`, `field_description`, `field_genre`, `field_publisher`, `field_artist`, `field_song`, `field_image`, `field_spotify`, `field_spotify_id` |
| Lag (`song`) | `field_length`, `field_spotify`, `field_spotify_id` |
| Listamaður (`artist`) | `field_bio`, `field_website`, `field_image`, `field_spotify`, `field_members` |

Titill er innbyggður Drupal-reitur. Fyrir tengingar við útgefendur og tegundir þarf einnig `publisher` efnisgerðina og `music_genre` orðasafnið. Fyrir myndir og Spotify-innfellingar þarf samsvarandi `image` og `spotify` miðlategundir. Verkefnið inniheldur `media_entity_spotify` fyrir Spotify-miðla.

`MusicSearchService` kallar á `SpotifyLookupService` og `DiscogsLookupService`. `MusicImportService` geymir yfirfarin gildi tímabundið fyrir viðkomandi notanda og fyllir þau inn í efnisformið.

## Ef leitin virkar ekki

- Ef þjónustan skilar villu strax við leit skaltu athuga Spotify-stillingarnar og að Discogs-lykillinn sé valinn, með læsilegri skrá í DDEV.
- Ef Drupal finnur ekki Key eftir að skipt er um grein skaltu keyra `ddev composer install`. Á eldri gagnagrunni þar sem Discogs-einingin er þegar virk gæti þurft að virkja Key af eldri grein sem ræsir áður en farið er aftur á nýju greinina og keyrt `ddev drush cr`.
- Ef vefurinn opnast en myndir vantar skaltu athuga að þær séu í `web/sites/default/files/`. Hreinsið svo skyndiminni með `ddev drush cr`.

