## Fixar

* **Google Analytics tappade sidvisningen och trafikkällan.** På sajter med Site Kit och GTM (eller en annan Google-tagg) samtidigt läste GTM Site Kits `config`-kommando och laddade GA4 förbi spärren. Sidvisningen skickades då med nekat samtycke innan besökaren hunnit svara, och skickades inte igen efter godkännandet. I GA4 syntes det som många besök med källan "Unassigned" och nästan ingen organisk trafik. CoCookie spärrar nu även inline-skriptet som hör till en spärrad tagg (`<handle>-js-after`), så att sidvisningen skickas först efter godkännandet, med samtycke och rätt källa.

Töm sidcachen efter uppdateringen.
