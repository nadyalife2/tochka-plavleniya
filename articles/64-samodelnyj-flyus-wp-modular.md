<!-- Готовая модульная версия статьи #64 для WordPress (тема theme4 / tchp + плагин tchp-content v1.1.2) -->
<!-- Метаполя паспорта (tchp_solder_alloy=pos61, tchp_temp_range=320 – 350 °C, FAQ и источники) передаются через seo/data/package_64.json (delivery_cli.py) — НЕ дублируйте #article-faq вручную! -->

<p>Самодельный флюс — это 20–30% сосновой канифоли в изопропаноле 99%. Для меди и выводных деталей при 320–350 °C (ПОС-61) его хватает, для мелких SMD нет. Дым канифоли вызывает астму, поэтому нужна вытяжка.</p>

<figure class="article-figure article-figure--full">
  <img src="/public/images/articles/64/art-64-hero-macro.jpg" alt="Кристаллы сосновой канифоли, изопропанол 99%, припой ПОС-61 и медная плата на верстаке" width="1200" height="675" loading="eager" fetchpriority="high" decoding="async" />
  <figcaption>Рис. 1. Компоненты самодельного спиртоканифольного флюса (СКФ) на рабочем столе.</figcaption>
</figure>

[tchp_pcb_connector lines="3" buses="2"]

[tchp_zine_card title="Что внутри канифоли и почему она вообще паяет" code="ХИМИЯ · ГОСТ 19113-84" id="sec-chemistry"]
[tchp_margin_note tilt="left"]Окно активности: 180–250 °C[/tchp_margin_note]
[tchp_step_split step="БАЗА" title="Зачем вообще нужен флюс" image="5.webp" bubble="Канифоль работает только в окне 180–250 °C." media_position="right" compact="1"]
<p>Многие до сих пор верят, что флюс — это «клей для припоя». Спойлер: припой не нужно уговаривать держаться за медь, ему просто мешает невидимая плёнка оксида CuO. Пока она на месте, расплавленный металл не смачивает дорожку и собирается в упрямый шарик из-за поверхностного натяжения.</p>
<p>Сосновая канифоль (ГОСТ 19113-84) примерно на 90% состоит из смоляных кислот, главная из них — абиетиновая (<code>C19H29COOH</code>). Около 70–80 °C она размягчается, а в окне <strong>180–250 °C</strong> работает как мягкая кислота: растворяет оксид (<code>CuO + 2 C19H29COOH → (C19H29COO)2Cu + H2O</code>) и укрывает чистую медь от воздуха.</p>
<p><strong>Итого:</strong> выше 260–280 °C канифоль не ускоряет пайку, а разлагается с чёрным нагаром и едким дымом. Для ПОС-61 (плавится при 183–190 °C) жало держат на <strong>320–350 °C</strong>, для SAC305 (плавится при 217–220 °C) — на <strong>340–370 °C</strong>.</p>
[/tchp_step_split]
<figure class="article-figure article-figure--full">
  <img src="/public/images/articles/64/art-64-temp-window.jpg" alt="График термоокна активности канифоли 180–250 °C и профили галтели при недогреве, норме и перегреве" width="1200" height="675" loading="lazy" decoding="async" />
  <figcaption>Рис. 2. Термоокно активности канифоли (пик 215–230 °C) и влияние температуры на форму шва.</figcaption>
</figure>
[/tchp_zine_card]

[tchp_pcb_connector lines="3" buses="2"]

[tchp_section_frame title="Как намешать флюс дома и не устроить пожар" variant="calc" id="sec-recipe"]
[tchp_checklist title="Пропорции СКФ 20–30% (без нагрева!)" items="Разотрите 2–3 г сосновой канифоли (ГОСТ 19113-84) в мелкую крошку|Залейте 7–8 г изопропилового спирта 99% (никакой водки и 70% антисептика)|Закройте стеклянную банку и трясите 10–15 минут без нагрева|Дайте отстояться и перелейте прозрачную часть в рабочий флакон"]
<figure class="article-figure article-figure--full">
  <img src="/public/images/articles/64/art-64-rosin-alcohol-recipe.jpg" alt="Схема приготовления спиртоканифольного флюса: 2–3 г канифоли и 7–8 г изопропанола 99% без нагрева" width="1200" height="675" loading="lazy" decoding="async" />
  <figcaption>Рис. 3. Пропорции спиртоканифольного флюса (20–30% по массе) и смешивание при комнатной температуре.</figcaption>
</figure>
[tchp_safety_warning title="Пожаробезопасность ИПС" level="warning"]
Температура вспышки изопропанола — около <strong>+12 °C</strong>. Наносите флюс кисточкой на холодную плату, а не капайте рядом с горячим жалом. На столе держите не больше 50–100 мл. Не добавляйте кислоту, аспирин или нашатырь — через пару месяцев дорожки прокорродируют.
[/tchp_safety_warning]
[/tchp_section_frame]

[tchp_pcb_connector lines="3" buses="2"]

[tchp_zine_card title="Запах «соснового леса», от которого садится дыхалка" code="HSE · NIOSH · OSHA" id="sec-health"]
[tchp_step_split step="ЗДОРОВЬЕ" title="Два удара по лёгким" image="2.webp" bubble="Вытяжка обязательна: 10–15 см от жала." media_position="left" compact="1"]
<p>Байка про «полезную сосновую смолу» заканчивается на отчётах пульмонологов. Первый удар — аэрозоль смоляных кислот (<code>C19H29COOH</code>), который работает как иммунный сенсибилизатор. Второй — формальдегид и ацетальдегид при перегреве выше 260–280 °C.</p>
<ul class="bullet-list">
  <li><strong>Профессиональная астма:</strong> дым канифоли — один из лидеров по вызову необратимой астмы у монтажников (HSE INDG 249).</li>
  <li><strong>Сенсибилизация навсегда:</strong> после накопления аллергии приступ запускает даже крошечный дым.</li>
  <li><strong>Пределы (ПДК):</strong> HSE — 0,05 мг/м³ (8 ч) по смоляным кислотам; OSHA/NIOSH — 0,1 мг/м³ по формальдегиду пиролиза. Данных о «безопасной дозе» для хобби-пайки нет.</li>
</ul>
[/tchp_step_split]
<figure class="article-figure article-figure--full">
  <img src="/public/images/articles/64/art-64-fume-safety.jpg" alt="Схема локальной вытяжки в 10–15 см от паяльного жала с угольным и HEPA-фильтром" width="1200" height="675" loading="lazy" decoding="async" />
  <figcaption>Рис. 4. Организация локальной вытяжки в 10–15 см от жала для отвода аэрозоля смоляных кислот.</figcaption>
</figure>
[/tchp_zine_card]

[tchp_pcb_connector lines="3" buses="2"]

[tchp_section_frame title="Самоделка против покупного флюса" variant="articles" id="sec-compare"]
[tchp_tech_table caption="Сравнение СКФ, геля no-clean (ROL0/ROL1) и активных флюсов" headers="Параметр|Самодельный (СКФ)|No-Clean (ROL0/ROL1)|Активный (ORM/ORH)" rows="Активность|низкая|средняя|высокая;Стабильность состава|зависит от куска смолы|по паспорту TDS|по паспорту TDS;Остатки|липкие, жёлто-коричневые|минимальные|коррозионные, смыть сразу;Смывка|изопропанол|часто не нужна|вода или спецсмывка;SMD шаг ≤ 0,5 мм|плохо (кипит и сдвигает)|да|да, с отмывкой;Класс IPC J-STD-004|нет|есть|есть"]
[tchp_compare defect_title="Ошибки (Брак)" norm_title="Приёмка (Норма)" defect_image="2.webp" defect_bubble="Выше 280 °C смола горит в нагар!" norm_image="1.webp" norm_bubble="Гладкий вогнутый мениск по IPC!"]
<ul><li>Шарик припоя, нет смачивания (угол контакта велик)</li><li>SMD-компонент уплывает из-за вскипания жидкого СКФ</li><li>Чёрный гигроскопичный нагар от перегрева</li></ul>
||
<ul><li>Вогнутый мениск с плавным переходом на площадку</li><li>Угол смачивания ориентировочно до 30° по IPC-A-610</li><li>Чистая зона пайки без нагара</li></ul>
[/tchp_compare]
<figure class="article-figure article-figure--full">
  <img src="/public/images/articles/64/art-64-defect-vs-norm.jpg" alt="Сравнение брака и нормы паяного шва по IPC-A-610" width="1200" height="675" loading="lazy" decoding="async" />
  <figcaption>Рис. 5. Критерий приёмки по IPC-A-610: непропай против вогнутой галтели.</figcaption>
</figure>
[tchp_postit title="Практическое правило" tone="pink"]
Для проводов и выводных резисторов домашнего СКФ хватает. На чистых платах с трубчатым припоем (1–3% флюса внутри) отдельный флюс вообще не нужен. На безымянном геле без класса IPC и TDS — никто не гарантирует, что внутри нет коррозионных кислот.
[/tchp_postit]
[/tchp_section_frame]

[tchp_pcb_connector lines="3" buses="2"]

[tchp_safety_warning title="Безопасность и средства защиты" level="danger"]
<ul class="bullet-list">
  <li><strong>Уставка жала:</strong> 320–350 °C (ПОС-61) и 340–370 °C (SAC305), чтобы не запускать пиролиз.</li>
  <li><strong>Вытяжка:</strong> забор воздуха в 10–15 см от жала (уголь + HEPA или выброс наружу). Бытовой респиратор вытяжку не заменяет.</li>
  <li><strong>Кожа и припой:</strong> нитриловые перчатки при работе с жидким флюсом и мытьё рук после пайки (ПОС-61 содержит свинец).</li>
  <li><strong>Огонь:</strong> ИПС вспыхивает от +12 °C — держать закрытым вдали от паяльника и фена.</li>
  <li><strong>Симптомы:</strong> при кашле или одышке прекратите работу и обратитесь к пульмонологу или аллергологу.</li>
</ul>
[/tchp_safety_warning]

[tchp_pcb_connector lines="3" buses="2"]

[tchp_result_strip title="Итог: СКФ — для проводов и THT, для SMD берите ROL0/ROL1" mascot="3.webp" anim_mascot="3-anim.webp" cta_text="Подобрать флюс в верстаке" cta_url="/interactive.php#flux-selector" breakout="1"]
Перед работой проверьте температуру жала, включите вытяжку и выберите правильный класс флюса по задаче. [tchp_otk_stamp inline="1" label="ОТК"]
[/tchp_result_strip]
