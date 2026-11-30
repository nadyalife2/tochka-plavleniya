import {
  AbsoluteFill,
  Sequence,
  useCurrentFrame,
  useVideoConfig,
  spring,
  interpolate,
} from "remotion";

// Дизайн-система «Точки Плавления»
const THEME = {
  bg: "#FAF6F0",        // Тёплая бумага
  card: "#F3EFE9",      // Карточки
  cardBorder: "#E5DED5",// Границы карточек
  text: "#1A1A1A",      // Основной графитовый текст
  muted: "#6B7280",     // Второстепенный текст
  accent: "#D97706",    // Янтарный акцент
  danger: "#DC2626",    // Опасность / предупреждение
  success: "#16A34A",   // Успех / норма
};

// --- Вспомогательные компоненты (SVG вместо внешних либ) ---
const IconDroplet: React.FC<{ color?: string }> = ({ color = THEME.accent }) => (
  <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
    <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z" />
  </svg>
);

const IconAlert: React.FC = () => (
  <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke={THEME.danger} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
    <line x1="12" y1="9" x2="12" y2="13" />
    <line x1="12" y1="17" x2="12.01" y2="17" />
  </svg>
);

const IconCheck: React.FC = () => (
  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke={THEME.success} strokeWidth="3" strokeLinecap="round" strokeLinejoin="round">
    <polyline points="20 6 9 17 4 12" />
  </svg>
);

// --- Шот 1: HookShot (0-5с) ---
const HookShot: React.FC = () => {
  const frame = useCurrentFrame();
  const { fps } = useVideoConfig();

  const titleScale = spring({
    frame,
    fps,
    config: { damping: 12 },
  });

  const cardY = interpolate(frame, [0, 20], [50, 0], {
    extrapolateRight: "clamp",
  });
  const cardOpacity = interpolate(frame, [0, 15], [0, 1], {
    extrapolateRight: "clamp",
  });

  return (
    <AbsoluteFill style={{ backgroundColor: THEME.bg, padding: 60, justifyContent: "center", alignItems: "center", fontFamily: "system-ui, sans-serif" }}>
      <div style={{ textAlign: "center", transform: `scale(${titleScale})`, marginBottom: 40 }}>
        <div style={{ fontSize: 22, color: THEME.accent, fontWeight: 700, textTransform: "uppercase", letterSpacing: 2, marginBottom: 12 }}>
          Практикум инженера • Статья №64
        </div>
        <h1 style={{ fontSize: 52, color: THEME.text, lineHeight: 1.2, margin: 0, fontWeight: 800 }}>
          Самодельный флюс<br />из канифоли
        </h1>
      </div>

      <div style={{
        opacity: cardOpacity,
        transform: `translateY(${cardY}px)`,
        backgroundColor: THEME.card,
        border: `2px solid ${THEME.cardBorder}`,
        borderRadius: 24,
        padding: 40,
        width: "100%",
        boxShadow: "0 10px 30px rgba(0,0,0,0.05)"
      }}>
        <div style={{ display: "flex", alignItems: "center", gap: 20, marginBottom: 24 }}>
          <IconDroplet />
          <div>
            <div style={{ fontSize: 24, fontWeight: 700, color: THEME.text }}>Состав</div>
            <div style={{ fontSize: 20, color: THEME.muted }}>20–30% канифоли в изопропаноле</div>
          </div>
        </div>

        <div style={{ borderTop: `1px solid ${THEME.cardBorder}`, paddingTop: 24, display: "flex", justifyContent: "space-between", alignItems: "center" }}>
          <div>
            <div style={{ fontSize: 20, fontWeight: 700, color: THEME.success }}>✓ Провода и выводы</div>
            <div style={{ fontSize: 20, fontWeight: 700, color: THEME.danger, marginTop: 8 }}>✕ Мелкий SMD (шаг ≤0.5)</div>
          </div>
        </div>
      </div>
    </AbsoluteFill>
  );
};

// --- Шот 2: MechanismShot (5-13с) ---
const MechanismShot: React.FC = () => {
  const frame = useCurrentFrame();
  const { fps } = useVideoConfig();

  const progress = spring({
    frame: frame - 15,
    fps,
    config: { damping: 15 },
  });

  return (
    <AbsoluteFill style={{ backgroundColor: THEME.bg, padding: 60, justifyContent: "center", fontFamily: "system-ui, sans-serif" }}>
      <div style={{ fontSize: 22, color: THEME.accent, fontWeight: 700, textTransform: "uppercase", letterSpacing: 2, marginBottom: 8 }}>
        Физика процесса
      </div>
      <h2 style={{ fontSize: 44, color: THEME.text, margin: "0 0 30px 0", fontWeight: 800 }}>
        Температурное окно
      </h2>

      {/* Формула */}
      <div style={{
        backgroundColor: THEME.card,
        border: `2px solid ${THEME.cardBorder}`,
        borderRadius: 20,
        padding: 24,
        marginBottom: 40,
        fontSize: 20,
        fontFamily: "monospace",
        color: THEME.text,
        textAlign: "center"
      }}>
        CuO + 2 C₁₉H₂₉COOH → Резинат меди + H₂O
      </div>

      {/* Термометр / шкала */}
      <div style={{ backgroundColor: THEME.card, border: `2px solid ${THEME.cardBorder}`, borderRadius: 24, padding: 30 }}>
        <div style={{ fontSize: 22, fontWeight: 700, marginBottom: 20, color: THEME.text }}>
          Активность флюса по шкале:
        </div>
        
        <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
          <div style={{ display: "flex", justifyContent: "space-between", fontSize: 20 }}>
            <span>70–80 °C</span>
            <span style={{ color: THEME.muted }}>Размягчение</span>
          </div>
          <div style={{ display: "flex", justifyContent: "space-between", fontSize: 20, fontWeight: 700, color: THEME.success }}>
            <span>180–250 °C</span>
            <span>Активная зона (растворение оксида)</span>
          </div>
          <div style={{ display: "flex", justifyContent: "space-between", fontSize: 20, fontWeight: 700, color: THEME.danger }}>
            <span>&gt; 260 °C</span>
            <span>Пиролиз и черный нагар</span>
          </div>
        </div>

        {/* Анимированный полозок */}
        <div style={{ marginTop: 30, height: 12, backgroundColor: THEME.cardBorder, borderRadius: 6, overflow: "hidden", position: "relative" }}>
          <div style={{
            position: "absolute",
            top: 0,
            left: 0,
            bottom: 0,
            width: `${interpolate(progress, [0, 1], [0, 75])}%`,
            backgroundColor: THEME.accent,
            borderRadius: 6,
          }} />
        </div>
      </div>
    </AbsoluteFill>
  );
};

// --- Шот 3: ChecklistShot (13-21с) ---
const ChecklistShot: React.FC = () => {
  const frame = useCurrentFrame();
  const { fps } = useVideoConfig();

  const steps = [
    "Разотрите 10 г канифоли в порошок",
    "Залейте 7–8 г изопропанола (20-30%)",
    "Встряхивайте 10–15 минут в банке",
    "Наносите кистью на холодную плату"
  ];

  return (
    <AbsoluteFill style={{ backgroundColor: THEME.bg, padding: 60, justifyContent: "center", fontFamily: "system-ui, sans-serif" }}>
      <div style={{ fontSize: 22, color: THEME.accent, fontWeight: 700, textTransform: "uppercase", letterSpacing: 2, marginBottom: 8 }}>
        Рецептура
      </div>
      <h2 style={{ fontSize: 44, color: THEME.text, margin: "0 0 30px 0", fontWeight: 800 }}>
        Как приготовить дома
      </h2>

      <div style={{ display: "flex", flexDirection: "column", gap: 20 }}>
        {steps.map((step, idx) => {
          const delay = idx * 15;
          const itemProgress = spring({
            frame: frame - delay,
            fps,
            config: { damping: 12 },
          });

          return (
            <div key={idx} style={{
              opacity: itemProgress,
              transform: `translateX(${interpolate(itemProgress, [0, 1], [-50, 0])}px)`,
              backgroundColor: THEME.card,
              border: `2px solid ${THEME.cardBorder}`,
              borderRadius: 20,
              padding: 24,
              display: "flex",
              alignItems: "center",
              gap: 20
            }}>
              <IconCheck />
              <div style={{ fontSize: 24, fontWeight: 600, color: THEME.text }}>
                {step}
              </div>
            </div>
          );
        })}
      </div>

      {/* Предупреждение о точке вспышки */}
      <div style={{
        marginTop: 30,
        backgroundColor: "#FEF2F2",
        border: `2px solid #FCA5A5`,
        borderRadius: 20,
        padding: 20,
        display: "flex",
        alignItems: "center",
        gap: 16
      }}>
        <IconAlert />
        <div style={{ fontSize: 20, color: THEME.danger, fontWeight: 700 }}>
          Точка вспышки IPA ~12 °C! Пары горят от жала.
        </div>
      </div>
    </AbsoluteFill>
  );
};

// --- Шот 4: SafetyShot (21-28с) ---
const SafetyShot: React.FC = () => {
  const frame = useCurrentFrame();
  const { fps } = useVideoConfig();

  const scale = spring({
    frame,
    fps,
    config: { damping: 10 },
  });

  return (
    <AbsoluteFill style={{ backgroundColor: THEME.bg, padding: 60, justifyContent: "center", fontFamily: "system-ui, sans-serif" }}>
      <div style={{ transform: `scale(${scale})` }}>
        <div style={{ display: "flex", alignItems: "center", gap: 16, marginBottom: 20 }}>
          <IconAlert />
          <div style={{ fontSize: 22, color: THEME.danger, fontWeight: 700, textTransform: "uppercase", letterSpacing: 2 }}>
            Безопасность и здоровье
          </div>
        </div>

        <h2 style={{ fontSize: 48, color: THEME.text, margin: "0 0 30px 0", fontWeight: 800, lineHeight: 1.2 }}>
          Вред испарений канифоли
        </h2>

        <div style={{ display: "flex", flexDirection: "column", gap: 20 }}>
          <div style={{ backgroundColor: THEME.card, border: `2px solid ${THEME.cardBorder}`, borderRadius: 20, padding: 24 }}>
            <div style={{ fontSize: 24, fontWeight: 700, color: THEME.text, marginBottom: 8 }}>
              1. Смоляные кислоты
            </div>
            <div style={{ fontSize: 20, color: THEME.muted }}>
              Главный сенсибилизатор. Вызывают профессиональную астму и кашель.
            </div>
          </div>

          <div style={{ backgroundColor: THEME.card, border: `2px solid ${THEME.cardBorder}`, borderRadius: 20, padding: 24 }}>
            <div style={{ fontSize: 24, fontWeight: 700, color: THEME.text, marginBottom: 8 }}>
              2. Пиролиз (&gt;260 °C)
            </div>
            <div style={{ fontSize: 20, color: THEME.muted }}>
              Формальдегид и альдегиды — раздражают глаза, нос и горло.
            </div>
          </div>
        </div>
      </div>
    </AbsoluteFill>
  );
};

// --- Шот 5: CTAShot (28-35с) ---
const CTAShot: React.FC = () => {
  const frame = useCurrentFrame();
  const { fps } = useVideoConfig();

  const opacity = interpolate(frame, [0, 20], [0, 1], {
    extrapolateRight: "clamp",
  });

  return (
    <AbsoluteFill style={{ backgroundColor: THEME.bg, padding: 60, justifyContent: "center", alignItems: "center", textAlign: "center", fontFamily: "system-ui, sans-serif" }}>
      <div style={{ opacity, width: "100%" }}>
        <div style={{ fontSize: 22, color: THEME.accent, fontWeight: 700, textTransform: "uppercase", letterSpacing: 2, marginBottom: 16 }}>
          Выводы
        </div>
        <h2 style={{ fontSize: 46, color: THEME.text, margin: "0 0 30px 0", fontWeight: 800, lineHeight: 1.2 }}>
          Что выбрать для работы?
        </h2>

        <div style={{ backgroundColor: THEME.card, border: `2px solid ${THEME.cardBorder}`, borderRadius: 24, padding: 36, marginBottom: 40, textAlign: "left" }}>
          <div style={{ fontSize: 22, fontWeight: 700, color: THEME.text, marginBottom: 12 }}>
            💡 Золотое правило:
          </div>
          <div style={{ fontSize: 20, color: THEME.muted, lineHeight: 1.5 }}>
            Для проводов достаточно самодельного раствора. Для SMD-компонентов используйте гели с известным классом по IPC J-STD-004 и делайте отмывку.
          </div>
        </div>

        <div style={{ fontSize: 28, fontWeight: 800, color: THEME.accent, letterSpacing: 1 }}>
          tochka-plavleniya.ru
        </div>
      </div>
    </AbsoluteFill>
  );
};

// --- Главный композитный компонент ---
export const ArticleVideo: React.FC = () => {
  return (
    <AbsoluteFill>
      <Sequence from={0} durationInFrames={150}>
        <HookShot />
      </Sequence>
      <Sequence from={150} durationInFrames={240}>
        <MechanismShot />
      </Sequence>
      <Sequence from={390} durationInFrames={240}>
        <ChecklistShot />
      </Sequence>
      <Sequence from={630} durationInFrames={210}>
        <SafetyShot />
      </Sequence>
      <Sequence from={840} durationInFrames={210}>
        <CTAShot />
      </Sequence>
    </AbsoluteFill>
  );
};