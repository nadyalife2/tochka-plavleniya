import React from 'react';
import { Composition, registerRoot } from 'remotion';
import { PCB3DVideo } from './PCB3DComp';
import timelineData from './camera_timeline.json';

export const RemotionRoot: React.FC = () => {
  return (
    <>
      <Composition
        id="PCB3DVideo"
        component={PCB3DVideo}
        durationInFrames={450}
        fps={timelineData.fps || 30}
        width={timelineData.width || 1080}
        height={timelineData.height || 1920}
      />
    </>
  );
};

registerRoot(RemotionRoot);
