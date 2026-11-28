import {
  AbsoluteFill,
  Sequence,
  useCurrentFrame,
  useVideoConfig,
  spring,
  interpolate,
} from "remotion";
import React from "react";

// Инженерная палитра «Точки Плавления» (/DESIGN.md)
const THEME = {
  bg: "#FAF6F0",          // Тёплая бумага
  cardBg: "#F0EAE1",      // Чуть темнее для карточек
  graphite: "#1A1A1A",    // Основной текст
  muted: "#666058",       // Второстепенный текст
  amber: "#D97706",       // Янтарный акцент
  amberLight: "#FEF3C7",  // Подложка акцента
  red: "#DC2626",         // Ошибка / опасность
  green: "#16A34A",       // Успех
  border: "#D1C9BE",      // Границы
};

export const Composition: React.FC = () => {
  const { fps } = useVideoConfig();

  return (
    <AbsoluteFill style={{ backgroundColor: THEME.bg, fontFamily: "Helvetica, Arial, sans-serif", color: THEME.graphite }}>
      
      {/* 1. HookShot (0 - 3с) */}
      <Sequence from={0} durationInFrames={90}>
        <HookShot fps={fps} />
      </Sequence>

      {/* 2. ReactionShot (3 - 9с) */}
      <Sequence from={90} durationInFrames={180}>
        <ReactionShot fps={fps} />
      </Sequence>

      {/* 3. ChecklistShot (9 - 16с) */}
      <Sequence from={270} durationInFrames={210}>
        <ChecklistShot fps={fps} />
      </Sequence>

      {/* 4. SafetyShot (16 - 21с) */}
      <Sequence from={480} durationInFrames={150}>
        <SafetyShot fps={fps} />
      </Sequence>

      {/* 5. CTAShot (21 - 25с) */}
      <Sequence from={630} durationInFrames={120}>
        <CTAShot fps={fps} />
      </Sequence>

    </AbsoluteFill>
  );
};

// --- КОМПОНЕНТЫ ШОТОВ ---

const HookShot: React.FC<{ fps: number }> = ({ fps }) => {
  const frame = useCurrentFrame();
  const progress = spring({ frame, fps, config: { damping: 12 } });

  const opacity = interpolate(frame, [0, 15], [0, 1], { extrapolateRight: "clamp" });

  return (
    <AbsoluteFill style={{ padding: 80, justifyContent: "center", alignItems: "center", opacity }}>
      <div style={{
        transform: `scale(${progress})`,
        backgroundColor: THEME.cardBg,
        border: `2px solid ${THEME.border}`,
        borderRadius: 24,
        padding: 60,
        width: "100%",
        boxShadow: "0 20px 40px rgba(0,0,0,0.05)"
      }}>
        <div style={{ 
          display: "inline-block", 
          backgroundColor: THEME.amberLight, 
          color: THEME.amber, 
          padding: "8:16px", 
          borderRadius: 8, 
          fontWeight: 700, 
          fontSize: 24, 
          marginBottom: 30,
          textTransform: "uppercase",
          letterSpacing: 2
        }}>
          Инженерный разбор #64
        </div>
        <h1 style={{ fontSize: 56, lineHeight: 1.2, margin: "0 0 30px 0", color: THEME.graphite }}>
          Самодельный флюс из канифоли: <span style={{ color: THEME.amber }}>экономный лайфхак</span> или инженерный мазохизм?
        </h1>
        <p style={{ fontSize: 28, color: THEME.muted, margin: 0 }}>
          Что происходит на молекулярном уровне при пайке «бабушкиным» спиртовым самомесом.
        </p>
      </div>
    </AbsoluteFill>
  );
};

const ReactionShot: React.FC<{ fps: number }> = ({ fps }) => {
  const frame = useCurrentFrame();
  const scale = spring({ frame, fps, config: { damping: 14 } });

  return (
    <AbsoluteFill style={{ padding: 80, justifyContent: "center", alignItems: "center" }}>
      <div style={{
        transform: `scale(${scale})`,
        width: "100%",
        display: "flex",
        flexDirection: "column",
        gap: 40
      }}>
        <div style={{ 
          backgroundColor: THEME.cardBg, 
          border: `2px solid ${THEME.border}`, 
          borderRadius: 20, 
          padding: 40 
        }}>
          <h2 style={{ fontSize: 36, marginTop: 0, color: THEME.amber }}>Химия процесса (t° &lt; 260°C)</h2>
          <div style={{ fontSize: 28, fontFamily: "monospace", backgroundColor: THEME.bg, padding: 24, borderRadius: 12, border: `1px solid ${THEME.border}` }}>
            CuO + 2C₁₉H₂₉COOH →<br/>(C₁₉H₂₉COO)₂Cu + H₂O
          </div>
          <p style={{ fontSize: 24, color: THEME.muted, marginBottom: 0 }}>
            Оксид меди растворяется, превращаясь в органическую соль. Металл готов к смачиванию ПОС-61.
          </p>
        </div>

        <div style={{ 
          backgroundColor: "#FEE2E2", 
          border: `2px solid #FCA5A5`, 
          borderRadius: 20, 
          padding: 40 
        }}>
          <h2 style={{ fontSize: 36, marginTop: 0, color: THEME.red }}>Ловушка перегрева (&gt; 280°C)</h2>
          <p style={{ fontSize: 26, color: "#991B1B", margin: 0 }}>
            Пиролиз смоляных кислот выделяет угарный газ (<strong style={{fontFamily: "monospace"}}>CO</strong>) и следы формальдегида (<strong style={{fontFamily: "monospace"}}>CH₂O</strong>). Флюс превращается в чёрный нерастворимый лак.
          </p>
        </div>
      </div>
    </AbsoluteFill>
  );
};

const ChecklistShot: React.FC<{ fps: number }> = ({ fps }) => {
  const frame = useCurrentFrame();

  const items = [
    { text: "Самодельная канифоль «на глаз» (липкая корка, осадок)", status: "err", delay: 10 },
    { text: "СКФ заводской: 25% канифоль + 75% IPA", status: "ok", delay: 40 },
    { text: "RMA / ЛТИ-120 с активаторами (требует отмывки)", status: "warn", delay: 70 },
  ];

  return (
    <AbsoluteFill style={{ padding: 80, justifyContent: "center" }}>
      <h2 style={{ fontSize: 44, marginBottom: 40 }}>Сравнение составов на верстаке</h2>
      <div style={{ display: "flex", flexDirection: "column", gap: 24 }}>
        {items.map((item, index) => {
          const itemProgress = spring({ frame: frame - item.delay, fps, config: { damping: 15 } });
          const opacity = interpolate(frame - item.delay, [0, 10], [0, 1], { extrapolateLeft: "clamp", extrapolateRight: "clamp" });

          let badgeColor = THEME.amber;
          let badgeText = "⚠️";
          if (item.status === "ok") { badgeColor = THEME.green; badgeText = "✅"; }
          if (item.status === "err") { badgeColor = THEME.red; badgeText = "❌"; }

          return (
            <div key={index} style={{
              opacity,
              transform: `translateY(${(1 - itemProgress) * 30}px)`,
              backgroundColor: THEME.cardBg,
              border: `2px solid ${THEME.border}`,
              padding: 30,
              borderRadius: 16,
              display: "flex",
              alignItems: "center",
              gap: 24,
              fontSize: 28
            }}>
              <span style={{ fontSize: 36 }}>{badgeText}</span>
              <span style={{ fontWeight: 500, color: THEME.graphite }}>{item.text}</span>
            </div>
          );
        })}
      </div>
    </AbsoluteFill>
  );
};

const SafetyShot: React.FC<{ fps: number }> = ({ fps }) => {
  const frame = useCurrentFrame();
  const progress = spring({ frame, fps, config: { damping: 12 } });

  return (
    <AbsoluteFill style={{ padding: 80, justifyContent: "center", alignItems: "center" }}>
      <div style={{
        transform: `scale(${progress})`,
        backgroundColor: THEME.cardBg,
        border: `3px solid ${THEME.amber}`,
        borderRadius: 24,
        padding: 50,
        width: "100%"
      }}>
        <div style={{ fontSize: 36, color: THEME.amber, fontWeight: 700, marginBottom: 20 }}>
          ⚠️ Безопасность и здоровье
        </div>
        <h3 style={{ fontSize: 38, margin: "0 0 20px 0" }}>Астма пайщика («Rosin Asthma»)</h3>
        <p style={{ fontSize: 28, lineHeight: 1.5, color: THEME.muted, margin: "0 0 30px 0" }}>
          Аэрозоли канифоли при постоянном вдыхании сенсибилизируют дыхательные пути.
        </p>
        <div style={{ backgroundColor: THEME.bg, padding: 24, borderRadius: 12, border: `1px solid ${THEME.border}`, fontSize: 26 }}>
          💨 <strong>Вытяжка обязательна:</strong> скорость потока в зоне пайки не менее <strong>0.5 м/с</strong> с угольным фильтром.
        </div>
      </div>
    </AbsoluteFill>
  );
};

const CTAShot: React.FC<{ fps: number }> = ({ fps }) => {
  const frame = useCurrentFrame();
  const progress = spring({ frame, fps, config: { damping: 12 } });

  return (
    <AbsoluteFill style={{ padding: 80, justifyContent: "center", alignItems: "center", textAlign: "center" }}>
      <div style={{
        transform: `scale(${progress})`,
        backgroundColor: THEME.graphite,
        color: THEME.bg,
        borderRadius: 30,
        padding: 60,
        width: "100%",
        boxShadow: "0 25px 50px rgba(0,0,0,0.2)"
      }}>
        <h2 style={{ fontSize: 48, margin: "0 0 20px 0" }}>Не экономь на копейках!</h2>
        <p style={{ fontSize: 28, color: THEME.border, margin: "0 0 40px 0" }}>
          Читай полный разбор ГОСТов и химических составов на портале инженеров-монтажников.
        </p>
        <div style={{
          display: "inline-block",
          backgroundColor: THEME.amber,
          color: THEME.graphite,
          padding: "20px 40px",
          borderRadius: 16,
          fontSize: 32,
          fontWeight: 700,
          letterSpacing: 1
        }}>
          tochka-plavleniya.ru
        </div>
      </div>
    </AbsoluteFill>
  );
};