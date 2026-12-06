import { useCallback, useEffect, useRef, useState } from 'react';
import jsQR from 'jsqr';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import { buttonClasses } from '@/components/ui/buttonStyles';
import { parseCheckInCode } from '@/utils/qr';

const NOT_OURS = 'That QR code is not a machine check-in code. Scan the code on your washer or dryer.';

/** Decode a QR code from a video frame or photo, scaled down to keep it quick. */
function readCode(source, width, height, maxSize) {
  const scale = Math.min(1, maxSize / Math.max(width, height));
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(width * scale);
  canvas.height = Math.round(height * scale);
  const context = canvas.getContext('2d', { willReadFrequently: true });
  context.drawImage(source, 0, 0, canvas.width, canvas.height);
  const { data } = context.getImageData(0, 0, canvas.width, canvas.height);
  return jsQR(data, canvas.width, canvas.height)?.data ?? null;
}

function cameraProblem(error) {
  if (error?.name === 'NotAllowedError') return 'Camera access was blocked. Allow the camera for this site, or take a photo of the code instead.';
  if (error?.name === 'NotFoundError') return 'No camera was found on this device. Take or choose a photo of the code instead.';
  return 'The camera could not be started. Take a photo of the code instead.';
}

/** Live camera scanner with a photo fallback. Calls onCode({ machine, token }). */
export default function QrScanner({ onCode }) {
  const videoRef = useRef(null);
  const streamRef = useRef(null);
  const timerRef = useRef(null);
  const sessionRef = useRef(0);
  const [state, setState] = useState('idle'); // idle | starting | scanning
  const [message, setMessage] = useState('');

  const stop = useCallback(() => {
    sessionRef.current += 1; // cancels a camera that is still starting
    clearTimeout(timerRef.current);
    streamRef.current?.getTracks().forEach((track) => track.stop());
    streamRef.current = null;
    setState('idle');
  }, []);

  // Never leave the camera running after leaving the page
  useEffect(() => stop, [stop]);

  const handleText = (text) => {
    const code = parseCheckInCode(text);
    if (!code) {
      setMessage(NOT_OURS);
      return false;
    }
    stop();
    onCode(code);
    return true;
  };

  const scanFrames = (session) => {
    const video = videoRef.current;
    if (session !== sessionRef.current || !video) return;
    if (video.videoWidth) {
      const text = readCode(video, video.videoWidth, video.videoHeight, 640);
      if (text && handleText(text)) return;
    }
    timerRef.current = setTimeout(() => scanFrames(session), 200);
  };

  const start = async () => {
    setMessage('');
    if (!navigator.mediaDevices?.getUserMedia) {
      setMessage('This browser only allows the live camera on a secure (https) address. Use "Take a photo" instead.');
      return;
    }
    const session = ++sessionRef.current;
    setState('starting');
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
      if (session !== sessionRef.current) {
        stream.getTracks().forEach((track) => track.stop());
        return;
      }
      streamRef.current = stream;
      videoRef.current.srcObject = stream;
      await videoRef.current.play();
      setState('scanning');
      scanFrames(session);
    } catch (error) {
      stop();
      setMessage(cameraProblem(error));
    }
  };

  const readPhoto = async (event) => {
    const file = event.target.files?.[0];
    event.target.value = ''; // the same file can be chosen again
    if (!file) return;
    stop();
    setMessage('');
    try {
      const image = await createImageBitmap(file);
      // Try a smaller copy first, then a sharper one for a code that is far away
      const text = readCode(image, image.width, image.height, 900) ?? readCode(image, image.width, image.height, 1800);
      if (text) handleText(text);
      else setMessage('No QR code was found in that photo. Move closer so the code fills the picture and try again.');
    } catch {
      setMessage('That file could not be read as a picture.');
    }
  };

  return (
    <div>
      <ErrorMessage message={message} className="mb-4" />

      <div className={`relative mx-auto aspect-square w-full max-w-sm overflow-hidden rounded-2xl bg-ink ${state === 'idle' ? 'hidden' : ''}`}>
        <video ref={videoRef} className="h-full w-full object-cover" playsInline muted aria-label="Camera preview" />
        <span className="pointer-events-none absolute inset-[18%] rounded-xl border-2 border-white/90" aria-hidden="true" />
        <p role="status" className="absolute inset-x-0 bottom-0 bg-ink/70 px-3 py-2 text-center text-[13px] text-white">
          {state === 'starting' ? 'Starting the camera…' : 'Point the camera at the QR code on your machine'}
        </p>
      </div>

      <div className="mt-4 flex flex-wrap justify-center gap-2">
        {state === 'idle' ? (
          <Button size="lg" onClick={start}>Scan QR code</Button>
        ) : (
          <Button size="lg" variant="secondary" onClick={stop}>Stop camera</Button>
        )}
        <label className={`${buttonClasses({ variant: 'secondary', size: 'lg' })} cursor-pointer focus-within:outline-2 focus-within:outline-rinse`}>
          Take a photo
          <input type="file" name="qr_photo" accept="image/*" capture="environment" onChange={readPhoto} className="sr-only" />
        </label>
      </div>
    </div>
  );
}
