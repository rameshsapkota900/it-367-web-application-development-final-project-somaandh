import { useEffect, useState } from 'react';
import QRCode from 'qrcode';
import Modal from '@/components/ui/Modal';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import LoadingState from '@/components/ui/LoadingState';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as machineService from '@/services/machine.service';
import { buttonClasses } from '@/components/ui/buttonStyles';
import { getApiErrorMessage } from '@/utils/apiError';
import { checkInUrl } from '@/utils/checkInUrl';

/** The code printed on a machine; scanning it opens the check-in page. */
export default function QrCodeModal({ machine, onClose }) {
  const details = useAsyncData(() => machineService.getMachine(machine.id), [machine.id]);
  const [image, setImage] = useState('');
  const [confirming, setConfirming] = useState(false);
  const action = useAction();
  const url = details.data?.check_in_url ? checkInUrl(window.location.origin, details.data.check_in_url) : '';

  useEffect(() => {
    if (url) QRCode.toDataURL(url, { width: 640, margin: 1 }).then(setImage);
  }, [url]);

  const regenerate = async () => {
    const { ok } = await action.run(() => machineService.regenerateQrToken(machine.id), 'New code created. Print it and replace the old one.');
    if (ok) {
      setConfirming(false);
      details.reload();
    }
  };

  return (
    <Modal open onClose={onClose} title={`Check-in code for ${machine.machine_number}`} description="Print it and stick it on the machine.">
      <ErrorMessage message={action.error || (details.error ? getApiErrorMessage(details.error) : '')} className="mb-4" />
      {action.notice && <p role="status" className="mb-4 rounded-[10px] bg-rinse-wash px-4 py-3 text-sm text-rinse-deep">{action.notice}</p>}
      {!image && !details.error && <LoadingState label="Making the code…" />}
      {image && (
        <>
          <figure className="print-area mx-auto w-fit text-center">
            <img src={image} alt={`QR code to check in to ${machine.machine_number}`} className="h-64 w-64" />
            <figcaption className="font-display text-2xl font-semibold">{machine.machine_number}</figcaption>
            <p className="text-sm text-ink-soft">Scan to check in to your booking</p>
          </figure>
          <p className="mt-3 break-all text-center text-xs text-ink-soft">{url}</p>
          <div className="mt-5 flex flex-wrap justify-center gap-2">
            <Button onClick={() => window.print()}>Print</Button>
            <a className={buttonClasses({ variant: 'secondary' })} href={image} download={`${machine.machine_number}-check-in.png`}>Download</a>
            {confirming ? (
              <Button variant="danger" disabled={action.busy} onClick={regenerate}>Yes, replace the code</Button>
            ) : (
              <Button variant="ghost" onClick={() => setConfirming(true)}>Make a new code</Button>
            )}
          </div>
          {confirming && <p className="mt-3 text-center text-[13px] text-ink-soft">The printed code on the machine will stop working.</p>}
        </>
      )}
    </Modal>
  );
}
