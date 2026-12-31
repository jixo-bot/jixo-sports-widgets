# Jixo Sports Widgets for WordPress

Add UFC and RAF coverage to a WordPress post with a Gutenberg block, an Elementor widget or a shortcode. Use **Match Center** to show a pre-fight comparison, live stats and the final result in the same spot as a bout progresses.

**[Download the installable plugin](https://jixo.bot/downloads/jixo-sports-widgets.zip)** · [Try the widgets](https://jixo.bot/free-sports-widgets) · [WordPress guide](https://jixo.bot/wordpress)

| Event rail | Match results |
| --- | --- |
| ![UFC Dallas event rail with Rodriguez and Garcia](https://raw.githubusercontent.com/jixo-bot/jixo-bot/main/ufc-event-rail.jpg) | ![UFC 303 result with Pereira and Procházka](https://raw.githubusercontent.com/jixo-bot/jixo-bot/main/ufc-303-result.jpg) |
| [See an events page](https://bareandbrawl.com/network/events/) | [See a RAF matchup article](https://bareandbrawl.com/news/sean-omalley-vs-marlon-moraes-raf-16-odds/) |

The screenshots show Jixo demos. Published widgets load current data from Jixo.

## Install and publish

Requires WordPress 6.2 or later and PHP 8.0 or later.

1. Download the installable ZIP above. In WordPress, open **Plugins → Add New Plugin → Upload Plugin**.
2. Select `jixo-sports-widgets.zip`, click **Install Now**, then **Activate Plugin**.
3. Open **Jixo → Create Widget** to preview a widget without an account. Try a rankings table, event rail, fight card, live match, match results, Tale of the Tape or Match Center.
4. Use **Jixo → Connect Account** to sign in and authorize your site. Choose an event or matchup, customize the widget and publish it.
5. Insert the saved widget in a post using one of the options below. Preview the post on mobile before publishing.

| Editor | How to insert a widget |
| --- | --- |
| Gutenberg | Add the **Jixo Sports Widget** block and select your widget. |
| Elementor | Search for **Jixo Sports Widgets** and choose the published widget. |
| Classic Editor | Paste the shortcode below and replace the sample ID with your published widget ID. |

```text
[jixo_widget id="wgt_8fk29dm4" width="100%" align="center"]
```

For two different widgets on one page, publish each separately and use its own ID.

## Hosted service and privacy

The plugin connects to Jixo for account authorization, searches, previews and hosted embeds. Publishing requires a Jixo account. The free plan includes Jixo branding. Optional diagnostics are off by default. See [external service details](readme.txt), [privacy policy](https://jixo.bot/privacy) and [terms](https://jixo.bot/terms).

## Support and development

For display issues, check that the site is authorized and the widget ID matches the published widget. When opening an issue, include your editor, WordPress and PHP versions and steps to reproduce. Remove credentials and private details from screenshots.

Plugin version **1.0.0** · [GPL v2 or later](LICENSE) · [Publisher program](https://jixo.bot/publishers)
