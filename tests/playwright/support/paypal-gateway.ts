import http from 'http';
import https from 'https';
import type { AddressInfo, Socket } from 'net';

/** One call Magento made to PayPal. */
export interface GatewayCall {
    host: string;
    fields: URLSearchParams;
}

/**
 * A stand-in for PayPal's NVP gateway and for Payflow Pro. Magento reaches the first as its PayPal
 * proxy and the second at its own address, so nothing leaves the machine. It approves every capture,
 * refund, void, authorisation and agreement change. It shows what Magento sends and does with the
 * answer, not that the real PayPal connection works.
 */
export class PaypalGateway {
    readonly calls: GatewayCall[] = [];
    private readonly proxy: http.Server = http.createServer();
    private readonly sockets = new Set<Socket>();
    private tls: https.Server | null = null;

    /**
     * Starts listening on a free local port.
     *
     * @returns {Promise<number>}
     */
    async listen(): Promise<number> {
        this.proxy.on('request', this.receive);
        this.proxy.on('connect', (request: http.IncomingMessage, socket: Socket) => {
            this.sockets.add(socket);
            socket.on('close', () => this.sockets.delete(socket));
            socket.on('error', () => socket.destroy());
            if (!this.tls) {
                socket.destroy();
                return;
            }
            socket.write('HTTP/1.1 200 Connection established\r\n\r\n');
            this.tls.emit('connection', socket);
        });
        await new Promise<void>((resolve) => this.proxy.listen(0, '127.0.0.1', resolve));

        return (this.proxy.address() as AddressInfo).port;
    }

    /**
     * Gives the gateway the certificate it answers with.
     *
     * @param {string} cert The certificate, PEM.
     * @param {string} key Its private key, PEM.
     * @returns {void}
     */
    secure(cert: string, key: string): void {
        this.tls = https.createServer({ cert, key }, this.receive);
    }

    /**
     * The names of the calls received so far.
     *
     * @returns {string[]}
     */
    methods(): string[] {
        return this.calls.map((call) => call.fields.get('METHOD') ?? '');
    }

    /**
     * Stops listening and drops open connections.
     *
     * @returns {Promise<void>}
     */
    async close(): Promise<void> {
        this.sockets.forEach((socket) => socket.destroy());
        await new Promise<void>((resolve) => this.proxy.close(() => resolve()));
    }

    /**
     * Records one call and answers it.
     *
     * @param {http.IncomingMessage} request The call.
     * @param {http.ServerResponse} response Its answer.
     * @returns {void}
     */
    private readonly receive = (request: http.IncomingMessage, response: http.ServerResponse): void => {
        let body = '';
        request.on('data', (chunk: Buffer) => { body += chunk.toString(); });
        request.on('end', () => {
            // Payflow Pro sends its field names in lower case, PayPal Express in upper case.
            const fields = new URLSearchParams(
                [...new URLSearchParams(body)].map(([name, value]) => [name.toUpperCase(), value]),
            );
            this.calls.push({ host: request.headers.host ?? '', fields });
            response.setHeader('Connection', 'close');
            response.end(new URLSearchParams(this.answer(fields)).toString());
        });
    };

    private answer(fields: URLSearchParams): Record<string, string> {
        const id = `PW-${Date.now()}-${this.calls.length}`;
        const payflow = { RESULT: '0', PNREF: id, RESPMSG: 'Approved' };
        switch (fields.get('TRXTYPE')) {
            case 'I':
                return { ...payflow, ORIGRESULT: '126', ORIGPNREF: fields.get('ORIGID') ?? '' };
            case 'A':
                return payflow;
        }
        const success = { ACK: 'Success', CORRELATIONID: id, VERSION: fields.get('VERSION') ?? '' };
        switch (fields.get('METHOD')) {
            case 'DoCapture':
                return {
                    ...success,
                    TRANSACTIONID: id,
                    AMT: fields.get('AMT') ?? '',
                    CURRENCYCODE: fields.get('CURRENCYCODE') ?? '',
                    PAYMENTSTATUS: 'Completed',
                    PENDINGREASON: 'None',
                };
            case 'RefundTransaction':
                return { ...success, REFUNDTRANSACTIONID: id, GROSSREFUNDAMT: fields.get('AMT') ?? '' };
            case 'DoVoid':
                return success;
            case 'BillAgreementUpdate':
                return {
                    ...success,
                    REFERENCEID: fields.get('REFERENCEID') ?? '',
                    BILLINGAGREEMENTSTATUS: fields.get('BILLINGAGREEMENTSTATUS') ?? '',
                };
            default:
                return { ACK: 'Failure', L_ERRORCODE0: '1', L_LONGMESSAGE0: 'Not part of the stand-in gateway' };
        }
    }
}
