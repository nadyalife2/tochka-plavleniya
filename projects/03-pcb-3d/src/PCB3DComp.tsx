/// <reference types="@react-three/fiber" />
import React from 'react';
import { AbsoluteFill, interpolate, spring, useCurrentFrame, useVideoConfig } from 'remotion';
import { ThreeCanvas } from '@remotion/three';
import { useThree } from '@react-three/fiber';
import { ProceduralPCB } from './ProceduralPCB';
import timelineData from './camera_timeline.json';

interface CameraRigProps {
  frame: number;
}

const CameraRig: React.FC<CameraRigProps> = ({ frame }) => {
  const { camera } = useThree();

  // Находим текущий активный шот
  const currentShot =
    timelineData.shots.find((s) => frame >= s.startFrame && frame < s.endFrame) ||
    timelineData.shots[timelineData.shots.length - 1];

  const { startFrame, endFrame, camera: camConfig } = currentShot;
  const progress = interpolate(frame, [startFrame, endFrame], [0, 1], {
    extrapolateLeft: 'clamp',
    extrapolateRight: 'clamp',
  });

  const posX = interpolate(progress, [0, 1], [camConfig.startPos[0], camConfig.endPos[0]]);
  const posY = interpolate(progress, [0, 1], [camConfig.startPos[1], camConfig.endPos[1]]);
  const posZ = interpolate(progress, [0, 1], [camConfig.startPos[2], camConfig.endPos[2]]);

  camera.position.set(posX, posY, posZ);
  camera.lookAt(camConfig.lookAt[0], camConfig.lookAt[1], camConfig.lookAt[2]);

  return null;
};

export const PCB3DVideo: React.FC = () => {
  const frame = useCurrentFrame();
  const { width, height, fps, durationInFrames } = useVideoConfig();

  // Текущий шот для текстовых плашек
  const currentShot =
    timelineData.shots.find((s) => frame >= s.startFrame && frame < s.endFrame) ||
    timelineData.shots[timelineData.shots.length - 1];

  const shotLocalFrame = frame - currentShot.startFrame;
  const cardSpring = spring({
    frame: shotLocalFrame,
    fps,
    config: { damping: 14, mass: 0.6 },
  });
  const cardOpacity = interpolate(shotLocalFrame, [0, 10], [0, 1], {
    extrapolateRight: 'clamp',
  });
  const cardY = interpolate(cardSpring, [0, 1], [30, 0]);

  return (
    <AbsoluteFill
      style={{
        backgroundColor: '#FAF6F0', // Фирменная тёплая бумага верстака /DESIGN.md
        color: '#0C0C0C',
        fontFamily: "'IBM Plex Sans', system-ui, sans-serif",
      }}
    >
      {/* 1. Интерактивная 3D-сцена Three.js */}
      <ThreeCanvas
        width={width}
        height={height}
        style={{ position: 'absolute', inset: 0 }}
      >
        {/* Мягкий тёплый общий рассеянный свет лаборатории */}
        <ambientLight intensity={1.5} color="#FFFBEB" />

        {/* Верхний мощный студийный софтбокс */}
        <directionalLight position={[6, 14, 8]} intensity={2.2} color="#FFFFFF" />

        {/* Фирменный янтарный контровой свет верстака «Точка Плавления» */}
        <directionalLight position={[-8, 10, -6]} intensity={1.6} color="#D97706" />

        {/* Холодный белый свет для контрастных бликов на зеркальном припое */}
        <directionalLight position={[-4, 6, 8]} intensity={1.2} color="#F1F5F9" />

        {/* Нижний отражённый свет от светлого мата верстака */}
        <directionalLight position={[0, -5, 4]} intensity={0.8} color="#EBE7DE" />

        <CameraRig frame={frame} />
        <ProceduralPCB />
      </ThreeCanvas>

      {/* 2. Верхний редакционный штамп и заголовок (/DESIGN.md) */}
      <div
        style={{
          position: 'absolute',
          top: 48,
          left: 48,
          right: 48,
          background: '#FFFFFF',
          border: '2px solid #111111',
          borderRadius: 14,
          padding: '20px 26px',
          boxShadow: '0 8px 24px rgba(0,0,0,0.06)',
          display: 'flex',
          justifyContent: 'space-between',
          alignItems: 'center',
          pointerEvents: 'none',
        }}
      >
        <div style={{ borderLeft: '5px solid #D97706', paddingLeft: 16 }}>
          <div
            style={{
              fontSize: 14,
              fontWeight: 800,
              color: '#D97706',
              letterSpacing: 2,
              fontFamily: "'JetBrains Mono', monospace",
            }}
          >
            {timelineData.subtitle}
          </div>
          <div
            style={{
              fontSize: 26,
              fontWeight: 800,
              color: '#0C0C0C',
              marginTop: 4,
              lineHeight: 1.2,
            }}
          >
            {timelineData.title}
          </div>
        </div>

        <div style={{ textAlign: 'right', display: 'flex', flexDirection: 'column', gap: 6, alignItems: 'flex-end' }}>
          <div
            style={{
              background: '#F6F6F6',
              border: '1.5px solid #111111',
              borderRadius: 6,
              padding: '5px 12px',
              fontFamily: "'JetBrains Mono', monospace",
              fontSize: 12,
              fontWeight: 700,
              color: '#0C0C0C',
            }}
          >
            [ГОСТ 21931-76 · IPC-A-610H]
          </div>
          <div
            style={{
              fontFamily: "'JetBrains Mono', monospace",
              fontSize: 12,
              color: '#6E7582',
              fontWeight: 600,
            }}
          >
            КАДР: {frame} / {durationInFrames} · 30 FPS
          </div>
        </div>
      </div>

      {/* 3. Нижняя выносная карточка с контролем качества и рукописной заметкой */}
      <div
        style={{
          position: 'absolute',
          bottom: 56,
          left: 48,
          right: 48,
          opacity: cardOpacity,
          transform: `translateY(${cardY}px)`,
          pointerEvents: 'none',
        }}
      >
        <div
          style={{
            background: '#FFFFFF',
            border: '2px solid #111111',
            borderRadius: 16,
            padding: '24px 28px',
            boxShadow: '0 12px 36px rgba(0,0,0,0.08)',
          }}
        >
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
            <span
              style={{
                background: '#D97706',
                color: '#FFFFFF',
                padding: '4px 12px',
                borderRadius: 6,
                fontSize: 12,
                fontWeight: 800,
                letterSpacing: 1.5,
                fontFamily: "'JetBrains Mono', monospace",
              }}
            >
              {currentShot.badge}
            </span>
            <span
              style={{
                fontFamily: "'JetBrains Mono', monospace",
                fontSize: 12,
                color: '#1A7F4C',
                fontWeight: 700,
              }}
            >
              ● СТАТУС: В НОРМЕ
            </span>
          </div>

          <div
            style={{
              fontSize: 24,
              fontWeight: 800,
              color: '#0C0C0C',
              lineHeight: 1.3,
            }}
          >
            {currentShot.callout}
          </div>

          {currentShot.handNote && (
            <div
              style={{
                marginTop: 10,
                fontSize: 22,
                color: '#D97706',
                fontFamily: "'Caveat', cursive, sans-serif",
                fontWeight: 600,
              }}
            >
              ✎ {currentShot.handNote}
            </div>
          )}
        </div>
      </div>
    </AbsoluteFill>
  );
};
