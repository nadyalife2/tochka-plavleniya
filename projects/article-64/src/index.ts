import React from 'react';
import { registerRoot, Composition } from 'remotion';
import { ArticleVideo } from './Composition';

export const RemotionRoot: React.FC = () => (
  React.createElement(Composition, { id: 'ArticleVideo', component: ArticleVideo, durationInFrames: 900, fps: 30, width: 1080, height: 1920 })
);

registerRoot(RemotionRoot);
