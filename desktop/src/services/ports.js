'use strict';

const net = require('net');

function isPortAvailable(port, host = '127.0.0.1') {
  return new Promise((resolve) => {
    const server = net.createServer();
    server.once('error', () => resolve(false));
    server.once('listening', () => {
      server.close(() => resolve(true));
    });
    server.listen(port, host);
  });
}

function getEphemeralPort(host = '127.0.0.1') {
  return new Promise((resolve, reject) => {
    const server = net.createServer();
    server.once('error', reject);
    server.listen(0, host, () => {
      const addr = server.address();
      server.close(() => resolve(addr.port));
    });
  });
}

async function findFreePort(preferredPort, host = '127.0.0.1') {
  if (preferredPort && (await isPortAvailable(preferredPort, host))) {
    return preferredPort;
  }
  return getEphemeralPort(host);
}

module.exports = {
  isPortAvailable,
  getEphemeralPort,
  findFreePort
};
