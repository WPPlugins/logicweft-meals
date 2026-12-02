import '@lwmeals/ui/tokens.css';
import '@lwmeals/ui/theme.css';
import '@lwmeals/ui/components.css';
import './styles.css';
import { UiPrefix } from '@logicweft/wc-ops-core-ui/components';
import { createElement } from 'react';
import { createRoot } from 'react-dom/client';
import { config } from './config';
import { __ } from './i18n';
import { MenuView } from './MenuView';
import { MyPlan } from './MyPlan';
import { Plans } from './Plans';

interface WpBlocks {
  registerBlockType: (name: string, settings: Record<string, unknown>) => void;
  getBlockType: (name: string) => unknown;
}

const wp = (window as unknown as { wp?: { blocks?: WpBlocks } }).wp;

if (config().editor && wp?.blocks) {
  // Block editor: both blocks are dynamic (rendered by PHP); the editor shows a placeholder.
  const placeholder = (text: string) => () => createElement('div', { className: 'lwmeals-block-placeholder' }, text);
  if (!wp.blocks.getBlockType('lwmeals/plans')) {
    wp.blocks.registerBlockType('lwmeals/plans', {
      apiVersion: 3,
      title: __('Meal plans', 'logicweft-meals'),
      category: 'woocommerce',
      icon: 'food',
      supports: { html: false },
      edit: placeholder(__('Your meal plans appear here, with the postcode check and sign-up.', 'logicweft-meals')),
      save: () => null,
    });
  }
  if (!wp.blocks.getBlockType('lwmeals/menu')) {
    wp.blocks.registerBlockType('lwmeals/menu', {
      apiVersion: 3,
      title: __('Weekly menu and meal picker', 'logicweft-meals'),
      category: 'woocommerce',
      icon: 'list-view',
      attributes: { plan: { type: 'number', default: 0 } },
      supports: { html: false },
      edit: placeholder(__('The weekly menu appears here; subscribers pick their meals.', 'logicweft-meals')),
      save: () => null,
    });
  }
} else {
  const mount = () => {
    document.querySelectorAll<HTMLElement>('[data-lwmeals-app]').forEach((el) => {
      if (el.dataset.lwmealsMounted) return;
      el.dataset.lwmealsMounted = '1';
      const app = el.dataset.lwmealsApp;
      const child = app === 'plans' ? createElement(Plans) : app === 'my-plan' ? createElement(MyPlan) : createElement(MenuView, { plan: Number(el.dataset.plan ?? 0) });
      createRoot(el).render(createElement(UiPrefix, { value: 'lwmeals', children: child }));
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount);
  else mount();
}
