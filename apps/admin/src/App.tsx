import { useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useAdmin } from './context';
import { KitchenDays } from './screens/KitchenDays';
import { Menus } from './screens/Menus';
import { Plans } from './screens/Plans';
import { Settings } from './screens/Settings';
import { Slots } from './screens/Slots';
import { Zones } from './screens/Zones';

export function App() {
  const { config } = useAdmin();
  const cx = useClasses();
  const screen = (() => {
    switch (config.screen) {
      case 'plans':
        return <Plans />;
      case 'menus':
        return <Menus />;
      case 'kitchen-days':
        return <KitchenDays />;
      case 'zones':
        return <Zones />;
      case 'slots':
        return <Slots />;
      case 'settings':
        return <Settings />;
      default:
        return null;
    }
  })();
  return <div className={cx('admin__screen')}>{screen}</div>;
}
