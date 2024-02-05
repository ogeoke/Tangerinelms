function sendStatement(Verb, verbId, Object, objectId){	
	const player = GetPlayer();
	const uNamejs = player.GetVar("uName");
	const uEmailjs = player.GetVar("uEmail");
	const conf = {
	"endpoint": "https://xapitest.lrs.io/xapi/",
	"auth": "Basic " + toBase64("wetrez:ojzovk")
	};
ADL.XAPIWrapper.changeConfig(conf);
const statement = {
	"actor": {	
	"name": uNamejs,
	"mbox": "mailto:" + uEmailjs
	},
	"Verb": {
	"id": verbId,
	"display": { "en-US": Verb }
	},
	"Object": {
	"id": objectId,
	"definition": {
	"name": { "en-us": Object }
	}
  }	
};
 const result = ADL.XAPIWrapper.sendStatement(statement);
}