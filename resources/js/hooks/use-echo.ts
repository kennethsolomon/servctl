import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { useEffect, useState } from 'react';

declare global {
    interface Window {
        Pusher: typeof Pusher;
    }
}

type EchoState = {
    echo: Echo | null;
    connected: boolean;
    disconnected: boolean;
};

export function useEcho(): EchoState {
    const [echoInstance, setEchoInstance] = useState<Echo | null>(null);
    const [connected, setConnected] = useState(false);
    const [disconnected, setDisconnected] = useState(false);

    useEffect(() => {
        if (
            !import.meta.env.VITE_REVERB_APP_KEY ||
            !import.meta.env.VITE_REVERB_HOST
        ) {
            return;
        }

        window.Pusher = Pusher;

        const echo = new Echo({
            broadcaster: 'reverb',
            key: import.meta.env.VITE_REVERB_APP_KEY,
            wsHost: import.meta.env.VITE_REVERB_HOST,
            wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
            wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
            forceTLS:
                (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
            enabledTransports: ['ws', 'wss'],
        });

        setEchoInstance(echo); // eslint-disable-line react-hooks/set-state-in-effect -- intentional: Echo instance created in effect, needs to be exposed via state

        const pusher = (echo.connector as { pusher: Pusher }).pusher;

        pusher.connection.bind('connected', () => {
            setConnected(true);
            setDisconnected(false);
        });

        pusher.connection.bind('disconnected', () => {
            setConnected(false);
            setDisconnected(true);
        });

        pusher.connection.bind('unavailable', () => {
            setConnected(false);
            setDisconnected(true);
        });

        return () => {
            echo.disconnect();
            setEchoInstance(null);
        };
    }, []);

    return { echo: echoInstance, connected, disconnected };
}
