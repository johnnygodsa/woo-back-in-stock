// The Playground CLI has no host option; this keeps the demo server (which logs visitors in) off the network.
const net = require( 'node:net' );
const { listen } = net.Server.prototype;

net.Server.prototype.listen = function ( port, ...rest ) {
	if ( typeof port === 'number' && typeof rest[ 0 ] !== 'string' ) {
		return listen.call( this, port, '127.0.0.1', ...rest );
	}
	return listen.call( this, port, ...rest );
};
