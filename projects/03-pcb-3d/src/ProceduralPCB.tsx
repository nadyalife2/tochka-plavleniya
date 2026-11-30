/// <reference types="@react-three/fiber" />
import React, { useMemo } from 'react';
import * as THREE from 'three';

export const ProceduralPCB: React.FC = () => {
  // Материалы лаборатории «Точка Плавления» по /DESIGN.md:
  // Матовый верстак #E8E4DC, маска платы #0F3822, чистая медь #D97706, зеркальный припой ПОС-61 #E2E8F0
  const materials = useMemo(() => {
    // 1. Текстура антистатического мата верстака (миллиметровая сетка)
    const matCanvas = document.createElement('canvas');
    matCanvas.width = 1024;
    matCanvas.height = 1024;
    const ctx = matCanvas.getContext('2d');
    if (ctx) {
      ctx.fillStyle = '#EDE9E1'; // Тёплый светло-серый верстак лаборатории
      ctx.fillRect(0, 0, 1024, 1024);

      // Мелкая сетка (миллиметровка)
      ctx.strokeStyle = 'rgba(185, 178, 165, 0.4)';
      ctx.lineWidth = 1;
      for (let i = 0; i <= 1024; i += 32) {
        ctx.beginPath();
        ctx.moveTo(i, 0);
        ctx.lineTo(i, 1024);
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(0, i);
        ctx.lineTo(1024, i);
        ctx.stroke();
      }

      // Крупная сетка 5 см
      ctx.strokeStyle = 'rgba(150, 140, 125, 0.6)';
      ctx.lineWidth = 2;
      for (let i = 0; i <= 1024; i += 128) {
        ctx.beginPath();
        ctx.moveTo(i, 0);
        ctx.lineTo(i, 1024);
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(0, i);
        ctx.lineTo(1024, i);
        ctx.stroke();
      }

      // Линейка и надпись в углу верстака
      ctx.fillStyle = 'rgba(110, 100, 88, 0.85)';
      ctx.font = 'bold 22px "JetBrains Mono", monospace';
      ctx.fillText('ТОЧКА ПЛАВЛЕНИЯ · ИНЖЕНЕРНЫЙ ВЕРСТАК [ESD-MAT]', 50, 70);
      ctx.font = '16px "JetBrains Mono", monospace';
      ctx.fillText('СЕТКА: 1 ДЕЛЕНИЕ = 1.0 ММ · КАЛИБРОВКА ОТК 2026', 50, 100);
    }
    const matTexture = new THREE.CanvasTexture(matCanvas);

    // 2. Шелкография платы (белые технические надписи и посадочные места)
    const silkCanvas = document.createElement('canvas');
    silkCanvas.width = 1024;
    silkCanvas.height = 768;
    const sctx = silkCanvas.getContext('2d');
    if (sctx) {
      sctx.fillStyle = 'rgba(0,0,0,0)'; // Прозрачный фон
      sctx.clearRect(0, 0, 1024, 768);

      sctx.strokeStyle = '#FFFFFF';
      sctx.fillStyle = '#FFFFFF';
      sctx.lineWidth = 3;

      // Логотип и ревизия платы (в верхней чистой зоне)
      sctx.font = 'bold 26px "JetBrains Mono", monospace';
      sctx.fillText('TOCHKA-PLAVLENIYA.RU', 70, 70);
      sctx.font = 'bold 18px "JetBrains Mono", monospace';
      sctx.fillText('BOARD: TCHP-QFN32 · REV 2.4', 70, 100);
      sctx.font = '15px "JetBrains Mono", monospace';
      sctx.fillText('[ГОСТ 21931-76 · IPC-A-610H CLASS 3]', 70, 125);

      // Рамка вокруг микроконтроллера U1 с ключом pin 1
      sctx.strokeRect(362, 234, 300, 300);
      sctx.beginPath();
      sctx.arc(390, 262, 10, 0, Math.PI * 2);
      sctx.fill();

      // Обозначения компонентов
      sctx.font = 'bold 24px "JetBrains Mono", monospace';
      sctx.strokeRect(170, 310, 110, 70);
      sctx.fillText('C1', 205, 300);

      sctx.strokeRect(170, 430, 110, 70);
      sctx.fillText('C2', 205, 420);

      sctx.strokeRect(740, 250, 110, 70);
      sctx.fillText('R1', 775, 240);

      sctx.strokeRect(740, 370, 110, 70);
      sctx.fillText('R2', 775, 360);

      sctx.strokeRect(730, 500, 150, 80);
      sctx.fillText('Y1 16MHz', 745, 490);

      // Контрольные точки (Test Points)
      sctx.font = 'bold 22px "JetBrains Mono", monospace';
      sctx.fillText('+3V3', 250, 680);
      sctx.fillText('GND', 420, 680);
      sctx.fillText('SWD', 580, 680);
    }
    const silkTexture = new THREE.CanvasTexture(silkCanvas);

    // 3. Лазерная гравировка на чипе QFN (маркировка кристалла)
    const chipCanvas = document.createElement('canvas');
    chipCanvas.width = 512;
    chipCanvas.height = 512;
    const cctx = chipCanvas.getContext('2d');
    if (cctx) {
      cctx.fillStyle = '#18181B'; // Матовый корпус микросхемы
      cctx.fillRect(0, 0, 512, 512);

      // Углубление для 1-го вывода (dot)
      cctx.fillStyle = '#09090B';
      cctx.beginPath();
      cctx.arc(60, 60, 24, 0, Math.PI * 2);
      cctx.fill();

      // Лазерная гравировка (светло-серая термопечать)
      cctx.fillStyle = '#A1A1AA';
      cctx.font = 'bold 36px "JetBrains Mono", monospace';
      cctx.fillText('TCHP-MCU', 150, 170);

      cctx.font = 'bold 32px "JetBrains Mono", monospace';
      cctx.fillText('STM32F401', 145, 230);

      cctx.font = '26px "JetBrains Mono", monospace';
      cctx.fillText('ARM CORTEX-M4', 125, 290);

      cctx.font = '22px "JetBrains Mono", monospace';
      cctx.fillText('2026-OTK · PASS', 140, 350);

      // Тонкая лазерная рамка
      cctx.strokeStyle = '#3F3F46';
      cctx.lineWidth = 4;
      cctx.strokeRect(20, 20, 472, 472);
    }
    const chipTexture = new THREE.CanvasTexture(chipCanvas);

    return {
      workbenchMat: new THREE.MeshStandardMaterial({
        map: matTexture,
        roughness: 0.85,
        metalness: 0.05,
      }),
      // Маска платы: классический благородный тёмно-зелёный глянец/сатин
      pcbSubstrate: new THREE.MeshStandardMaterial({
        color: '#0E3622',
        roughness: 0.35,
        metalness: 0.15,
      }),
      // Текстура шелкографии
      pcbSilkscreen: new THREE.MeshBasicMaterial({
        map: silkTexture,
        transparent: true,
        opacity: 0.95,
      }),
      // Верхняя крышка чипа с гравировкой
      chipTopMaterial: new THREE.MeshStandardMaterial({
        map: chipTexture,
        roughness: 0.45,
        metalness: 0.1,
      }),
      // Медные проводники и полигоны (натуральная полированная медь)
      copperTrace: new THREE.MeshStandardMaterial({
        color: '#D97706',
        roughness: 0.22,
        metalness: 0.85,
      }),
      // Зеркальный припой ПОС-61 (Sn61Pb39 / SAC305) с высоким отражением
      solderJoint: new THREE.MeshStandardMaterial({
        color: '#F8FAFC',
        roughness: 0.06,
        metalness: 0.98,
      }),
      // Корпус микросхемы QFN (матовый термостойкий компаунд)
      icEpoxy: new THREE.MeshStandardMaterial({
        color: '#18181B',
        roughness: 0.55,
        metalness: 0.15,
      }),
      // Керамика SMD конденсаторов (0805 / 0603)
      capacitorBody: new THREE.MeshStandardMaterial({
        color: '#C29B78',
        roughness: 0.45,
        metalness: 0.1,
      }),
      // Резисторы SMD
      resistorBody: new THREE.MeshStandardMaterial({
        color: '#111827',
        roughness: 0.5,
        metalness: 0.1,
      }),
      // Кварцевый резонатор (металлический корпус)
      metalCan: new THREE.MeshStandardMaterial({
        color: '#E2E8F0',
        roughness: 0.1,
        metalness: 0.95,
      }),
      // Позолоченные крепёжные отверстия и контактные кольца
      goldPad: new THREE.MeshStandardMaterial({
        color: '#F59E0B',
        roughness: 0.2,
        metalness: 0.9,
      }),
      holeInner: new THREE.MeshStandardMaterial({
        color: '#090D0B',
        roughness: 0.9,
      }),
    };
  }, []);

  return (
    <group position={[0, 0, 0]}>
      {/* 1. Реалистичный антистатический мат верстака (ESD Mat) снизу */}
      <mesh
        material={materials.workbenchMat}
        position={[0, -0.22, 0]}
        rotation={[-Math.PI / 2, 0, 0]}
      >
        <planeGeometry args={[26, 20]} />
      </mesh>

      {/* 2. Основа печатной платы (FR-4, 1.6 мм) */}
      <mesh material={materials.pcbSubstrate} position={[0, -0.06, 0]}>
        <boxGeometry args={[10, 0.22, 7.5]} />
      </mesh>

      {/* 3. Слой белой шелкографии на поверхности платы */}
      <mesh
        material={materials.pcbSilkscreen}
        position={[0, 0.052, 0]}
        rotation={[-Math.PI / 2, 0, 0]}
      >
        <planeGeometry args={[10, 7.5]} />
      </mesh>

      {/* 4. Позолоченные крепёжные отверстия в 4-х углах платы */}
      {[
        [-4.3, -3.1],
        [4.3, -3.1],
        [-4.3, 3.1],
        [4.3, 3.1],
      ].map(([x, z], idx) => (
        <group key={`mount-hole-${idx}`} position={[x, 0.053, z]}>
          {/* Золотое кольцо контактной площадки */}
          <mesh material={materials.goldPad} rotation={[-Math.PI / 2, 0, 0]}>
            <ringGeometry args={[0.26, 0.52, 32]} />
          </mesh>
          {/* Сквозное отверстие в текстолите */}
          <mesh material={materials.holeInner} rotation={[-Math.PI / 2, 0, 0]}>
            <circleGeometry args={[0.25, 32]} />
          </mesh>
        </group>
      ))}

      {/* 5. Медные трассы и шины питания (Traces) */}
      {/* Вертикальные трассы шины питания */}
      {[-1.8, -1.2, -0.6, 0.6, 1.2, 1.8].map((x, i) => (
        <mesh
          key={`tr-v-top-${i}`}
          position={[x, 0.054, -2.6]}
          material={materials.copperTrace}
        >
          <boxGeometry args={[0.09, 0.015, 1.8]} />
        </mesh>
      ))}
      {[-1.5, -0.9, 0.9, 1.5].map((x, i) => (
        <mesh
          key={`tr-v-bot-${i}`}
          position={[x, 0.054, 2.6]}
          material={materials.copperTrace}
        >
          <boxGeometry args={[0.09, 0.015, 1.8]} />
        </mesh>
      ))}
      {/* Боковые трассы к фильтрам */}
      <mesh position={[-2.4, 0.054, 0]} material={materials.copperTrace}>
        <boxGeometry args={[1.5, 0.015, 0.12]} />
      </mesh>
      <mesh position={[2.4, 0.054, 0.3]} material={materials.copperTrace}>
        <boxGeometry args={[1.5, 0.015, 0.12]} />
      </mesh>

      {/* 6. Центральный микроконтроллер (QFN-32 / ARM Cortex-M) */}
      <group position={[0, 0.05, 0]}>
        {/* Корпус микросхемы */}
        <mesh material={materials.icEpoxy} position={[0, 0.15, 0]}>
          <boxGeometry args={[2.9, 0.2, 2.9]} />
        </mesh>
        {/* Верхняя грань с лазерной гравировкой */}
        <mesh
          material={materials.chipTopMaterial}
          position={[0, 0.255, 0]}
          rotation={[-Math.PI / 2, 0, 0]}
        >
          <planeGeometry args={[2.88, 2.88]} />
        </mesh>

        {/* 32 контактных вывода QFN с вогнутыми галтелями припоя по ГОСТ/IPC */}
        {[-1.05, -0.75, -0.45, -0.15, 0.15, 0.45, 0.75, 1.05].map((coord, i) => (
          <group key={`qfn-pin-set-${i}`}>
            {/* Верхний ряд */}
            <mesh position={[coord, 0.04, -1.58]} material={materials.solderJoint}>
              <boxGeometry args={[0.18, 0.07, 0.42]} />
            </mesh>
            {/* Нижний ряд */}
            <mesh position={[coord, 0.04, 1.58]} material={materials.solderJoint}>
              <boxGeometry args={[0.18, 0.07, 0.42]} />
            </mesh>
            {/* Левый ряд */}
            <mesh position={[-1.58, 0.04, coord]} material={materials.solderJoint}>
              <boxGeometry args={[0.42, 0.07, 0.18]} />
            </mesh>
            {/* Правый ряд */}
            <mesh position={[1.58, 0.04, coord]} material={materials.solderJoint}>
              <boxGeometry args={[0.42, 0.07, 0.18]} />
            </mesh>
          </group>
        ))}
      </group>

      {/* 7. Конденсаторы развязки питания C1, C2 (SMD 0805) */}
      {[
        [-2.3, 0.08, -0.8],
        [-2.3, 0.08, 0.6],
      ].map(([x, y, z], i) => (
        <group key={`smd-cap-${i}`} position={[x, y, z]}>
          {/* Керамический корпус */}
          <mesh material={materials.capacitorBody}>
            <boxGeometry args={[0.9, 0.35, 0.55]} />
          </mesh>
          {/* Припаянные выводы (оловянные колпачки с галтелью) */}
          <mesh position={[-0.42, 0, 0]} material={materials.solderJoint}>
            <boxGeometry args={[0.2, 0.37, 0.57]} />
          </mesh>
          <mesh position={[0.42, 0, 0]} material={materials.solderJoint}>
            <boxGeometry args={[0.2, 0.37, 0.57]} />
          </mesh>
        </group>
      ))}

      {/* 8. Подтягивающие резисторы R1, R2 (SMD 0805) */}
      {[
        [2.6, 0.07, -1.2],
        [2.6, 0.07, -0.2],
      ].map(([x, y, z], i) => (
        <group key={`smd-res-${i}`} position={[x, y, z]}>
          {/* Чёрный корпус резистора */}
          <mesh material={materials.resistorBody}>
            <boxGeometry args={[0.9, 0.28, 0.55]} />
          </mesh>
          {/* Припой на контактах */}
          <mesh position={[-0.42, 0, 0]} material={materials.solderJoint}>
            <boxGeometry args={[0.2, 0.3, 0.57]} />
          </mesh>
          <mesh position={[0.42, 0, 0]} material={materials.solderJoint}>
            <boxGeometry args={[0.2, 0.3, 0.57]} />
          </mesh>
        </group>
      ))}

      {/* 9. Кварцевый резонатор 16 МГц (металлический зеркальный корпус SMD 3225) */}
      <group position={[2.7, 0.12, 1.2]}>
        <mesh material={materials.metalCan}>
          <boxGeometry args={[1.3, 0.36, 0.9]} />
        </mesh>
        <mesh position={[-0.6, -0.06, 0]} material={materials.solderJoint}>
          <boxGeometry args={[0.18, 0.22, 0.85]} />
        </mesh>
        <mesh position={[0.6, -0.06, 0]} material={materials.solderJoint}>
          <boxGeometry args={[0.18, 0.22, 0.85]} />
        </mesh>
      </group>

      {/* 10. Позолоченные контрольные точки (Test Points) */}
      {[
        [-2.8, 2.5],
        [-1.2, 2.5],
        [0.4, 2.5],
      ].map(([x, z], i) => (
        <mesh
          key={`tp-point-${i}`}
          material={materials.goldPad}
          position={[x, 0.055, z]}
          rotation={[-Math.PI / 2, 0, 0]}
        >
          <circleGeometry args={[0.24, 24]} />
        </mesh>
      ))}
    </group>
  );
};
