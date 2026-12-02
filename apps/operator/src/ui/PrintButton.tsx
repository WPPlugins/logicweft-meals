import { Button } from '@logicweft/wc-ops-core-ui/components';
import { printUrl } from '../config';
import { useApp } from '../context';

export interface PrintButtonProps {
  label: string;
  /** Print view parameters: kind (prep or slips), date, week, slot, ids. */
  params: Record<string, string>;
  variant?: 'primary' | 'secondary' | 'ghost';
}

/** Opens the print view (Printing\PrintPage) in a new tab; it prints itself on load. */
export function PrintButton({ label, params, variant = 'secondary' }: PrintButtonProps) {
  const { config } = useApp();
  return (
    <Button variant={variant} size="staff" onClick={() => window.open(printUrl(config, params), '_blank', 'noopener')}>
      {label}
    </Button>
  );
}
